<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import {
    Breadcrumbs,
    Button,
    DataTable,
    FilterDropdown,
    Icon,
    KpiCard,
    PageEmpty,
    PageHeader,
    PageZone,
    Pagination,
    StatusBadge,
    TextInput,
} from '@lunarphp/panel';
import PagesBulkActionsToolbar, { type BulkAction } from '../components/PagesBulkActionsToolbar.vue';
import PageTreeSortable, { type PageMove, type PageTreeNode } from '../components/PageTreeSortable.vue';

interface BreadcrumbItem {
    label: string;
    current?: boolean;
}

interface PageRow {
    id: number;
    title: string;
    slug: string;
    status: 'draft' | 'published';
    status_label: string;
    status_tone: 'sage' | 'warn';
    published_at: string | null;
    parent_id?: number | null;
    depth?: number;
    has_children?: boolean;
    filter_match?: boolean;
    missing_languages?: string[];
    edit_url: string;
    move_url?: string;
    _actions?: Record<string, string>;
    [key: string]: unknown;
}

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    from: number | null;
    to: number | null;
    total: number;
}

interface RowAction {
    key: string;
    label: string;
    icon?: string | null;
    method: string;
    primary: boolean;
    confirmation?: string | null;
}

const props = defineProps<{
    pages: Paginated<PageRow>;
    tableActions: RowAction[];
    tableBulkActions: BulkAction[];
    columns: { key: string; label: string; width?: string; type?: { name: string; options?: Record<string, unknown> } }[];
    totalCount: number;
    kpis: { total: number; published: number; draft: number };
    filters: { q?: string; status?: string; sort?: string; direction?: string; view?: string };
    view: 'list' | 'tree';
    treeActive: boolean;
    maxDepth: number;
    urls: { index: string; create: string };
}>();

const { t } = useI18n();

const missingCodes = (row: { missing_languages?: string[] }): string =>
    (row.missing_languages ?? []).map((code) => code.toUpperCase()).join(', ');

const storedView = (() => {
    try {
        return localStorage.getItem('content_pages_view');
    } catch {
        return null;
    }
})();
const viewMode = ref<'list' | 'tree'>((props.filters.view === 'tree' || props.view === 'tree' || storedView === 'tree') ? 'tree' : 'list');
const reorderMode = ref(false);
const reorderBusy = ref(false);
const collapsedIds = ref<Set<number>>((() => {
    try {
        const stored: unknown = JSON.parse(localStorage.getItem('content_pages_collapsed') ?? '[]');

        return new Set(Array.isArray(stored) ? stored.filter((id): id is number => Number.isInteger(id)) : []);
    } catch {
        return new Set<number>();
    }
})());
const selected = ref<(string | number)[]>([]);
const hasBulkActions = computed(() => props.tableBulkActions.length > 0);

// A new result set (filter, sort or page change, or a finished bulk action) invalidates the selection.
watch(() => props.pages.data, () => {
    selected.value = [];
});


onMounted(() => {
    const explicitView = new URLSearchParams(window.location.search).has('view');

    if (!explicitView && (storedView === 'tree' || storedView === 'list') && storedView !== props.view) {
        setView(storedView);
    }
});

const breadcrumbs: BreadcrumbItem[] = [
    { label: t('content-pages::pages.nav_group') },
    { label: t('content-pages::pages.nav_pages'), current: true },
];

const statusOptions = [
    { value: 'all', label: t('content-pages::pages.filter_all_statuses') },
    { value: 'published', label: t('content-pages::pages.status_published') },
    { value: 'draft', label: t('content-pages::pages.status_draft') },
];

const listSortOptions: { value: string; label: string; sort?: string; direction?: string }[] = [
    { value: 'recent', label: t('content-pages::pages.sort_recent'), sort: 'created_at', direction: 'desc' },
    { value: 'title', label: t('content-pages::pages.sort_title'), sort: 'title', direction: 'asc' },
    { value: 'published', label: t('content-pages::pages.sort_published'), sort: 'published_at', direction: 'desc' },
];
// Tree order sends no sort: the server only keeps the tree when no explicit sort is requested.
const treeSortOption = { value: 'tree', label: t('content-pages::pages.sort_tree') };
const sortOptions = computed(() => (viewMode.value === 'tree' ? [treeSortOption, ...listSortOptions] : listSortOptions));
const defaultSortKey = (): string => (viewMode.value === 'tree' ? 'tree' : 'recent');

const q = ref(props.filters.q ?? '');
const statusFilter = ref<string>(props.filters.status ?? 'all');
const sortKey = ref<string>(
    listSortOptions.find((o) => o.sort === props.filters.sort && o.direction === props.filters.direction)?.value ?? defaultSortKey(),
);

const reload = (): void => {
    const sortOption = sortOptions.value.find((o) => o.value === sortKey.value) ?? sortOptions.value[0];

    router.get(
        props.urls.index,
        {
            view: viewMode.value,
            q: q.value || undefined,
            status: statusFilter.value === 'all' ? undefined : statusFilter.value,
            sort: sortOption.sort,
            direction: sortOption.direction,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

watch([statusFilter, sortKey], reload);

// Reordering only makes sense for the complete, unsorted tree: leave it when a filter, search or sort flattens it.
watch(
    () => props.treeActive && !(!!q.value.trim() || statusFilter.value !== 'all'),
    (available) => {
        if (!available) {
            reorderMode.value = false;
        }
    },
);

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(q, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(reload, 300);
});

const hasActiveFilters = computed(() => !!q.value.trim() || statusFilter.value !== 'all');

const clearFilters = (): void => {
    q.value = '';
    statusFilter.value = 'all';
};

type KpiKey = 'total' | 'published' | 'draft';

const activeKpi = computed<KpiKey | null>(() => {
    if (statusFilter.value === 'published' && !q.value.trim()) return 'published';
    if (statusFilter.value === 'draft' && !q.value.trim()) return 'draft';
    if (!hasActiveFilters.value) return 'total';
    return null;
});

// Clears the search and applies the tile's status in one watcher flush, so a single reload fires.
const focusKpi = (which: KpiKey): void => {
    q.value = '';
    statusFilter.value = which === 'total' ? 'all' : which;
};

const setView = (view: 'list' | 'tree'): void => {
    viewMode.value = view;
    reorderMode.value = false;
    const previousSort = sortKey.value;
    sortKey.value = defaultSortKey();

    try {
        localStorage.setItem('content_pages_view', view);
    } catch {
        // Persistence is best-effort.
    }

    // A changed sort key reloads through its watcher: one request per toggle.
    if (previousSort === sortKey.value) {
        reload();
    }
};

const toggleCollapsed = (id: number): void => {
    const collapsing = !collapsedIds.value.has(id);
    const next = new Set(collapsedIds.value);
    next.has(id) ? next.delete(id) : next.add(id);
    collapsedIds.value = next;

    if (collapsing) {
        const start = props.pages.data.findIndex((row) => row.id === id);
        const depth = props.pages.data[start]?.depth ?? 0;
        const hidden = new Set<number>();

        for (const row of props.pages.data.slice(start + 1)) {
            if ((row.depth ?? 0) <= depth) break;
            hidden.add(row.id);
        }

        selected.value = selected.value.filter((key) => !hidden.has(Number(key)));
    }

    try {
        localStorage.setItem('content_pages_collapsed', JSON.stringify([...next]));
    } catch {
        // Persistence is best-effort.
    }
};

const visibleRows = computed(() => {
    if (!props.treeActive) {
        return props.pages.data;
    }

    const hiddenBelow: number[] = [];

    return props.pages.data.filter((row) => {
        const depth = row.depth ?? 0;

        while (hiddenBelow.length && depth <= hiddenBelow[hiddenBelow.length - 1]) {
            hiddenBelow.pop();
        }

        if (hiddenBelow.length) {
            return false;
        }

        if (row.has_children && collapsedIds.value.has(row.id)) {
            hiddenBelow.push(depth);
        }

        return true;
    });
});

const treeNodes = computed<PageTreeNode[]>(() => {
    const nodes = new Map<number, PageTreeNode>();
    const roots: PageTreeNode[] = [];

    props.pages.data.forEach((row) => {
        nodes.set(row.id, { ...(row as PageRow & Omit<PageTreeNode, 'children'>), children: [] });
    });

    nodes.forEach((node) => {
        const parent = node.parent_id ? nodes.get(node.parent_id) : undefined;
        parent ? parent.children.push(node) : roots.push(node);
    });

    return roots;
});

const canReorder = computed(() => props.treeActive && !hasActiveFilters.value && !reorderMode.value);
const enterReorder = (): void => {
    selected.value = [];
    reorderMode.value = true;
};
const reordering = computed(() => props.treeActive && reorderMode.value && !hasActiveFilters.value);

const movePage = (move: PageMove): void => {
    reorderBusy.value = true;
    router.post(props.pages.data.find((row) => row.id === move.id)?.move_url ?? `${props.urls.index}/${move.id}/move`, move, {
        preserveScroll: true,
        onError: () => router.reload(),
        onFinish: () => {
            reorderBusy.value = false;
        },
    });
};

const kpiCards = computed(() => [
    { key: 'total' as const, label: t('content-pages::pages.kpi_total_label'), value: props.kpis.total, hint: t('content-pages::pages.kpi_total_hint'), tone: 'neutral' as const, icon: 'globe' },
    { key: 'published' as const, label: t('content-pages::pages.kpi_published_label'), value: props.kpis.published, hint: t('content-pages::pages.kpi_published_hint'), tone: 'sage' as const, icon: 'check' },
    { key: 'draft' as const, label: t('content-pages::pages.kpi_draft_label'), value: props.kpis.draft, hint: t('content-pages::pages.kpi_draft_hint'), tone: 'warn' as const, icon: 'edit' },
]);
</script>

<template>
    <div data-screen-label="Pages" class="contents">
        <Breadcrumbs :items="breadcrumbs">
            <template #actions>
                <a href="https://docs.lunarphp.com/" target="_blank" rel="noopener">
                    <Button icon="help"><span class="hidden sm:inline">{{ t('common.docs') }}</span></Button>
                </a>
            </template>
        </Breadcrumbs>

        <PageHeader :title="t('content-pages::pages.title')" :description="t('content-pages::pages.description')" icon="globe">
            <template #actions>
                <Link :href="urls.create">
                    <Button variant="primary" icon="plus">{{ t('content-pages::pages.new_page') }}</Button>
                </Link>
            </template>
        </PageHeader>

        <div class="px-4 sm:px-5 lg:px-7 max-w-[1400px] w-full mx-auto pt-5 pb-7">
            <PageZone region="main" position="before" />

            <div class="mb-5 grid grid-cols-1 sm:grid-cols-3 gap-3">
                <KpiCard
                    v-for="kpi in kpiCards"
                    :key="kpi.key"
                    :label="kpi.label"
                    :value="kpi.value"
                    :hint="kpi.hint"
                    :tone="kpi.tone"
                    :icon="kpi.icon"
                    :active="activeKpi === kpi.key"
                    @click="focusKpi(kpi.key)"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2 mb-4 min-h-[34px]">
                <template v-if="!(hasBulkActions && selected.length)">
                    <div class="flex-1 max-w-[280px] min-w-[180px]">
                        <TextInput v-model="q" clearable :placeholder="t('content-pages::pages.search_placeholder')">
                            <template #prefix><Icon name="search" cls="sm" /></template>
                        </TextInput>
                    </div>
                    <FilterDropdown v-model="statusFilter" :label="t('content-pages::pages.filter_status')" :options="statusOptions" default-value="all" />
                    <FilterDropdown v-model="sortKey" :label="t('common.sort')" :options="sortOptions" :default-value="defaultSortKey()" />
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        class="text-[12px] text-ink-500 underline underline-offset-2 whitespace-nowrap rounded-sm hover:text-ink-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sage/35"
                        @click="clearFilters"
                    >{{ t('content-pages::pages.clear_filters') }}</button>
                    <div class="flex-1" />
                    <div class="inline-flex p-0.5 rounded-md border border-line bg-surface-2" role="group" :aria-label="t('content-pages::pages.view_toggle_label')">
                        <button
                            type="button"
                            :aria-pressed="viewMode === 'list'"
                            :class="['px-2 py-1 rounded text-[11.5px]', viewMode === 'list' ? 'bg-surface shadow-sm text-ink-900' : 'text-ink-500 hover:text-ink-900']"
                            @click="setView('list')"
                        >{{ t('content-pages::pages.view_list') }}</button>
                        <button
                            type="button"
                            :aria-pressed="viewMode === 'tree'"
                            :class="['px-2 py-1 rounded text-[11.5px]', viewMode === 'tree' ? 'bg-surface shadow-sm text-ink-900' : 'text-ink-500 hover:text-ink-900']"
                            @click="setView('tree')"
                        >{{ t('content-pages::pages.view_tree') }}</button>
                    </div>
                    <Button v-if="canReorder" size="sm" icon="grip" @click="enterReorder">{{ t('content-pages::pages.reorder') }}</Button>
                    <Button v-if="reordering" size="sm" icon="check" @click="reorderMode = false">{{ t('content-pages::pages.reorder_done') }}</Button>
                    <span class="text-[11.5px] text-ink-500 whitespace-nowrap">{{ t('content-pages::pages.count_of', { shown: pages.total, total: totalCount }) }}</span>
                </template>

                <PagesBulkActionsToolbar
                    v-else
                    :actions="tableBulkActions"
                    :selected="selected"
                    @clear="selected = []"
                    @done="selected = []"
                />
            </div>

            <div v-if="reordering" class="bg-surface border border-line rounded-xl shadow-sm overflow-hidden">
                <div class="px-3.5 py-2.5 bg-surface-2 border-b border-line text-[11px] uppercase tracking-[0.06em] text-ink-500 font-medium">
                    {{ t('content-pages::pages.reorder_help') }}
                </div>
                <PageTreeSortable :nodes="treeNodes" :parent-id="null" :depth="0" :max-depth="maxDepth" :busy="reorderBusy" @move="movePage" />
            </div>

            <DataTable
                v-else
                :columns="columns"
                :rows="visibleRows"
                :row-to="(row) => row.edit_url as string"
                :row-actions="tableActions"
                :selectable="hasBulkActions"
                :selected="selected"
                @update:selected="selected = $event"
            >
                <template #empty>
                    <PageEmpty :title="hasActiveFilters ? t('content-pages::pages.empty_title') : t('content-pages::pages.empty_none_title')">
                        {{ hasActiveFilters ? t('content-pages::pages.empty_description') : t('content-pages::pages.empty_none_description') }}
                        <div v-if="hasActiveFilters" class="mt-3">
                            <Button @click="clearFilters">{{ t('content-pages::pages.clear_filters') }}</Button>
                        </div>
                    </PageEmpty>
                </template>

                <template #cell-title="{ row }">
                    <div class="flex items-center gap-1 min-w-0" :style="{ paddingLeft: `${(row.depth ?? 0) * 18}px` }">
                        <button
                            v-if="treeActive && row.has_children"
                            type="button"
                            class="inline-flex items-center justify-center w-4 h-4 text-ink-500 hover:text-ink-900 transition-transform"
                            :class="collapsedIds.has(row.id) ? '' : 'rotate-90'"
                            :aria-expanded="!collapsedIds.has(row.id)"
                            :aria-label="`${collapsedIds.has(row.id) ? t('content-pages::pages.expand') : t('content-pages::pages.collapse')}: ${row.title}`"
                            @click.stop.prevent="toggleCollapsed(row.id)"
                        ><Icon name="chevRight" cls="sm" /></button>
                        <span v-else-if="treeActive" class="w-4 h-4" />
                        <span class="truncate" :class="row.filter_match === false || row.title_missing ? 'text-ink-400' : ''">{{ row.title }}</span>
                        <span
                            v-if="row.missing_languages?.length"
                            class="content-pages-missing-chip font-mono uppercase"
                            data-testid="missing-languages"
                            :title="t('content-pages::pages.missing_translation_tooltip', { languages: missingCodes(row) })"
                        >
                            <span aria-hidden="true">{{ row.missing_languages.join(' ') }}</span>
                            <span class="sr-only">{{ t('content-pages::pages.missing_translation_badge', { languages: missingCodes(row) }) }}</span>
                        </span>
                    </div>
                </template>

                <template #cell-slug="{ row }">
                    <span class="font-mono text-[12px] text-ink-500 truncate">{{ row.slug }}</span>
                </template>

                <template #cell-status="{ row }">
                    <StatusBadge :tone="row.status_tone as 'sage' | 'warn'" dot>{{ row.status_label }}</StatusBadge>
                </template>
            </DataTable>

            <div v-if="!treeActive && !reordering" class="mt-4">
                <Pagination :meta="pages" />
            </div>

            <PageZone region="main" position="after" />
        </div>
    </div>
</template>
