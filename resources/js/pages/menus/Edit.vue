<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import {
    Breadcrumbs,
    Button,
    ConfirmDialog,
    FieldLabel,
    PageEmpty,
    PageHeader,
    PageZone,
    StatusBadge,
    TextInput,
    type BreadcrumbItem,
} from '@lunarphp/panel';
import MenuAddItems, { type PageOption } from '../../components/MenuAddItems.vue';
import MenuTree, { type MenuNodeMove, type MenuNodePatch } from '../../components/MenuTree.vue';
import Section from '../../components/Section.vue';
import type { LanguageOption } from '../../translations';
import {
    canDrop,
    cloneTree,
    countMissingLanguage,
    countNodes,
    findNode,
    flatten,
    indexByKey,
    listDepthOf,
    moveNode,
    removeNode,
    treeSignature,
    walkNodes,
    type MenuNode,
} from '../../menuTree';

interface MenuForm {
    id: number;
    name: string;
    handle: string;
    revision: number;
}

const props = defineProps<{
    menu: MenuForm | null;
    items: MenuNode[];
    pages: PageOption[];
    languages: LanguageOption[];
    maxDepth: number;
    urls: {
        index: string;
        store?: string;
        tree?: string;
        destroy?: string;
        targetSearch?: string;
    };
}>();

const { t } = useI18n();

const isEdit = computed(() => props.menu !== null);
const defaultCode = computed(() => props.languages.find((language) => language.default)?.code ?? props.languages[0]?.code ?? 'en');
const confirmingDelete = ref(false);

const form = useForm({
    name: props.menu?.name ?? '',
    handle: props.menu?.handle ?? '',
    revision: props.menu?.revision ?? 0,
});

// The tree is edited locally and saved in one request; it never writes into the props.
const tree = ref<MenuNode[]>(cloneTree(props.items));
const loadedSignature = ref(treeSignature(tree.value));
const collapsed = ref<Set<string>>(new Set());
const expanded = ref<Set<string>>(new Set());
// Flat index (as sent) to row key, so `items.N.*` errors find their row even after later edits.
const submittedKeys = ref<string[]>([]);

const treeDirty = computed(() => treeSignature(tree.value) !== loadedSignature.value);
const dirty = computed(() => treeDirty.value || form.isDirty);
const itemCount = computed(() => countNodes(tree.value));

const flaggedCounts = computed(() => {
    let missing = 0;
    let unpublished = 0;

    walkNodes(tree.value, (node) => {
        if (node.target?.state === 'missing') {
            missing++;
        } else if (node.target?.state === 'unpublished') {
            unpublished++;
        }
    });

    return { missing, unpublished };
});

// Only drives the "missing translation" markers, not which language a field edits.
const checkableLanguages = computed(() => props.languages.filter((language) => !language.default));
const checkCode = ref<string | null>(checkableLanguages.value[0]?.code ?? null);
const missingCount = computed(() => (checkCode.value ? countMissingLanguage(tree.value, checkCode.value) : 0));

const handleChanged = computed(() => isEdit.value && props.menu !== null && form.handle !== props.menu.handle);

// Server errors: `name`, `handle`, `revision` and `items.N.field` (N = flat pre-order index).
const errorsByKey = computed<Record<string, string[]>>(() => {
    const result: Record<string, string[]> = {};

    for (const [field, message] of Object.entries(form.errors)) {
        const match = /^items\.(\d+)(?:\.|$)/.exec(field);

        if (!match) {
            continue;
        }

        const key = submittedKeys.value[Number(match[1])];

        if (key !== undefined) {
            (result[key] ??= []).push(message as string);
        }
    }

    return result;
});

const itemsWithErrors = computed(() => Object.keys(errorsByKey.value).length);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { label: t('content-pages::pages.nav_group') },
    { label: t('content-pages::pages.nav_menus'), href: props.urls.index },
    { label: props.menu?.name || t('content-pages::pages.new_menu'), current: true },
]);

const onAdd = (nodes: MenuNode[]): void => {
    tree.value.push(...nodes);
};

const onMove = (move: MenuNodeMove): void => {
    const node = findNode(tree.value, move.key);

    // The Sortable hook already refuses deep drops; this keeps the data valid regardless.
    if (!node || !canDrop(listDepthOf(tree.value, move.parentKey), node, props.maxDepth)) {
        return;
    }

    moveNode(tree.value, move.key, move.parentKey, move.index);
};

const onRemove = (key: string): void => {
    removeNode(tree.value, key);
    collapsed.value = new Set([...collapsed.value].filter((other) => other !== key));
    expanded.value = new Set([...expanded.value].filter((other) => other !== key));
};

const onUpdate = ({ key, patch }: { key: string; patch: MenuNodePatch }): void => {
    const node = findNode(tree.value, key);

    if (node) {
        Object.assign(node, patch);
    }
};

const toggleIn = (set: Set<string>, key: string): Set<string> => {
    const next = new Set(set);

    if (!next.delete(key)) {
        next.add(key);
    }

    return next;
};

const collapseAll = (): void => {
    const keys = new Set<string>();

    walkNodes(tree.value, (node) => {
        if (node.children.length > 0) {
            keys.add(node.key);
        }
    });
    collapsed.value = keys;
};

const submit = (): void => {
    if (!isEdit.value) {
        form.post(props.urls.store!);

        return;
    }

    submittedKeys.value = flatten(tree.value).map((item) => item.key);

    form
        .transform((data) => ({ ...data, items: flatten(tree.value) }))
        .put(props.urls.tree!, { preserveScroll: true });
};

const destroy = (): void => {
    router.delete(props.urls.destroy!, { preserveScroll: true });
};

// Saving redirects back here with fresh props (and new item ids). Adopt them when they are what
// was just saved, or when there is nothing unsaved to lose; a validation error or a revision
// conflict reloads the old server state, and then the editor keeps the unsaved tree.
watch(
    () => props.items,
    (incoming) => {
        if (!props.menu) {
            return;
        }

        const savedWhatWeHave = treeSignature(incoming) === treeSignature(tree.value);

        if (!savedWhatWeHave && treeDirty.value) {
            return;
        }

        if (savedWhatWeHave) {
            // Same content, new keys: carry the open/collapsed rows over by position.
            const oldKeys = [...indexByKey(tree.value).keys()];
            const newKeys = [...indexByKey(incoming).keys()];
            const remap = (set: Set<string>): Set<string> =>
                new Set([...set].map((key) => newKeys[oldKeys.indexOf(key)]).filter((key): key is string => key !== undefined));

            collapsed.value = remap(collapsed.value);
            expanded.value = remap(expanded.value);
        } else {
            collapsed.value = new Set();
            expanded.value = new Set();
        }

        tree.value = cloneTree(incoming);
        loadedSignature.value = treeSignature(tree.value);

        if (savedWhatWeHave || !form.isDirty) {
            form.defaults({ name: props.menu.name, handle: props.menu.handle, revision: props.menu.revision });
            form.reset();
        } else {
            // The tree on screen is now the server's, so the next save must be based on its revision;
            // the typed name and handle stay.
            form.revision = props.menu.revision;
            form.defaults('revision', props.menu.revision);
        }
    },
);

const warnBeforeLeaving = (event: BeforeUnloadEvent): void => {
    if (dirty.value) {
        event.preventDefault();
        event.returnValue = '';
    }
};

onMounted(() => window.addEventListener('beforeunload', warnBeforeLeaving));
onBeforeUnmount(() => window.removeEventListener('beforeunload', warnBeforeLeaving));
</script>

<template>
    <div class="contents">
        <Breadcrumbs :items="breadcrumbs">
            <template #actions>
                <span v-if="isEdit && dirty" class="hidden sm:inline text-[11.5px] text-warn-ink" role="status">{{ t('content-pages::pages.menu_unsaved') }}</span>
                <Button type="submit" variant="primary" form="content-pages-menu-form" :disabled="form.processing">
                    {{ isEdit ? t('content-pages::pages.menu_save') : t('content-pages::pages.menu_create') }}
                </Button>
            </template>
        </Breadcrumbs>

        <PageHeader :title="menu?.name || t('content-pages::pages.new_menu')" icon="menu">
            <template v-if="menu" #description>
                <span class="font-mono">{{ menu.handle }}</span>
            </template>
            <template #actions>
                <Button v-if="isEdit" icon="trash" class="!text-danger" :disabled="form.processing" @click="confirmingDelete = true">
                    {{ t('content-pages::pages.action_delete') }}
                </Button>
            </template>
        </PageHeader>

        <div class="px-4 sm:px-5 lg:px-7 max-w-[1400px] w-full mx-auto pt-5 pb-7">
            <PageZone region="main" position="before" />

            <form id="content-pages-menu-form" @submit.prevent="submit">
                <div
                    v-if="itemsWithErrors > 0"
                    role="alert"
                    class="mb-4 rounded-lg border border-danger px-3 py-2 text-[12px] text-danger"
                >
                    {{ t('content-pages::pages.menu_errors_summary', { count: itemsWithErrors }) }}
                </div>
                <p v-if="form.errors.revision" role="alert" class="mb-4 text-[12px] text-danger">{{ form.errors.revision }}</p>

                <Section :title="t('content-pages::pages.menu_details_title')">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <FieldLabel>{{ t('content-pages::pages.menu_name_label') }}</FieldLabel>
                            <TextInput v-model="form.name" :invalid="!!form.errors.name" />
                            <p v-if="form.errors.name" class="mt-1 text-[11px] text-danger">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <FieldLabel :hint="t('content-pages::pages.menu_handle_hint')">{{ t('content-pages::pages.menu_handle_label') }}</FieldLabel>
                            <TextInput v-model="form.handle" mono :invalid="!!form.errors.handle" />
                            <p v-if="form.errors.handle" class="mt-1 text-[11px] text-danger">{{ form.errors.handle }}</p>
                        </div>
                    </div>
                    <div
                        v-if="handleChanged"
                        role="status"
                        class="mt-4 rounded-lg border border-warn-border bg-warn-soft px-3 py-2 text-[12px] text-warn-ink"
                    >
                        {{ t('content-pages::pages.menu_handle_changed_warning') }}
                    </div>
                </Section>

                <p v-if="!isEdit" class="mt-4 text-[12.5px] text-ink-500">{{ t('content-pages::pages.menu_save_first') }}</p>

                <div v-else class="mt-6 flex flex-col gap-8 lg:grid lg:grid-cols-[320px_minmax(0,1fr)]">
                    <aside class="min-w-0">
                        <div class="content-pages-menu-sticky lg:sticky lg:top-[60px]">
                            <MenuAddItems
                                :pages="pages"
                                :languages="languages"
                                :default-code="defaultCode"
                                :target-search-url="urls.targetSearch!"
                                @add="onAdd"
                            />
                        </div>
                    </aside>

                    <div class="min-w-0">
                        <div class="bg-surface border border-line rounded-xl shadow-sm overflow-hidden">
                            <div class="flex flex-wrap items-center gap-2 px-3.5 py-2.5 bg-surface-2 border-b border-line">
                                <h2 class="m-0 text-sm font-semibold text-ink-900">{{ t('content-pages::pages.menu_items_title') }}</h2>
                                <span class="text-[11.5px] text-ink-500">{{ itemCount }}</span>
                                <StatusBadge v-if="flaggedCounts.missing" tone="warn" dot>{{ flaggedCounts.missing }} {{ t('content-pages::pages.menu_target_missing_badge') }}</StatusBadge>
                                <StatusBadge v-if="flaggedCounts.unpublished" tone="warn" dot>{{ flaggedCounts.unpublished }} {{ t('content-pages::pages.menu_target_unpublished_badge') }}</StatusBadge>
                                <StatusBadge v-if="checkCode && missingCount > 0" tone="warn" dot>{{ t('content-pages::pages.menu_missing_summary', { language: checkCode.toUpperCase(), count: missingCount }) }}</StatusBadge>
                                <div class="flex-1" />
                                <select
                                    v-if="checkableLanguages.length > 0"
                                    v-model="checkCode"
                                    class="h-[22px] px-1 border border-line-strong rounded-md bg-surface text-[10.5px] font-mono uppercase tracking-wide text-ink-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sage/35"
                                    :aria-label="t('content-pages::pages.menu_check_language')"
                                    :title="t('content-pages::pages.menu_check_language')"
                                >
                                    <option v-for="language in checkableLanguages" :key="language.code" :value="language.code" :title="language.name ?? language.code">
                                        {{ language.code.toUpperCase() }}
                                    </option>
                                </select>
                                <template v-if="itemCount > 0">
                                    <Button size="sm" @click="collapsed = new Set()">{{ t('content-pages::pages.menu_expand_all') }}</Button>
                                    <Button size="sm" @click="collapseAll">{{ t('content-pages::pages.menu_collapse_all') }}</Button>
                                </template>
                            </div>
                            <p class="m-0 px-3.5 py-2 border-b border-line text-[11.5px] text-ink-500">
                                {{ t('content-pages::pages.menu_tree_help', { max: maxDepth }) }}
                            </p>

                            <MenuTree
                                v-if="tree.length > 0"
                                :nodes="tree"
                                :parent-key="null"
                                :depth="0"
                                :max-depth="maxDepth"
                                :languages="languages"
                                :default-code="defaultCode"
                                :errors="errorsByKey"
                                :collapsed="collapsed"
                                :expanded="expanded"
                                :check-code="checkCode"
                                @move="onMove"
                                @remove="onRemove"
                                @toggle-collapse="collapsed = toggleIn(collapsed, $event)"
                                @toggle-edit="expanded = toggleIn(expanded, $event)"
                                @update-node="onUpdate"
                            />
                            <PageEmpty v-else :title="t('content-pages::pages.menu_tree_empty')">
                                {{ t('content-pages::pages.menu_tree_empty_description') }}
                            </PageEmpty>
                        </div>
                    </div>
                </div>
            </form>

            <PageZone region="main" position="after" />
        </div>

        <ConfirmDialog
            v-model:open="confirmingDelete"
            :title="t('content-pages::pages.confirm_delete_menu_title')"
            :confirm-label="t('content-pages::pages.action_delete')"
            tone="danger"
            @confirm="destroy"
        >
            {{ t('content-pages::pages.confirm_delete_menu') }}
        </ConfirmDialog>
    </div>
</template>
