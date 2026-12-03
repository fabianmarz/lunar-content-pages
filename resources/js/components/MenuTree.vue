<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Sortable from 'sortablejs';
import { FieldLabel, Icon, StatusBadge, Toggle } from '@lunarphp/panel';
import TranslatedField from './TranslatedField.vue';
import type { LanguageOption } from '../translations';
import { isMissingLanguage, looksSafeUrl, subtreeHeight, type MenuNode } from '../menuTree';

export interface MenuNodeMove {
    key: string;
    parentKey: string | null;
    index: number;
}

export interface MenuNodePatch {
    label?: MenuNode['label'];
    url?: MenuNode['url'];
    new_tab?: boolean;
}

const props = defineProps<{
    nodes: MenuNode[];
    parentKey: string | null;
    depth: number;
    maxDepth: number;
    languages: LanguageOption[];
    defaultCode: string;
    errors: Record<string, string[]>;
    collapsed: Set<string>;
    expanded: Set<string>;
    checkCode?: string | null;
}>();

const emit = defineEmits<{
    move: [move: MenuNodeMove];
    remove: [key: string];
    'toggle-collapse': [key: string];
    'toggle-edit': [key: string];
    'update-node': [update: { key: string; patch: MenuNodePatch }];
}>();

const { t } = useI18n();
const listEl = ref<HTMLElement>();
let sortable: Sortable | undefined;
let originalNext: Element | null = null;
let deniedList: HTMLElement | undefined;

const clearDenied = (): void => {
    deniedList?.classList.remove('content-pages-tree-denied');
    deniedList = undefined;
};

onMounted(() => {
    sortable = new Sortable(listEl.value!, {
        group: 'content-pages-menu-tree',
        handle: '.menu-drag-handle',
        animation: 150,
        ghostClass: 'opacity-40',
        fallbackOnBody: true,
        swapThreshold: 0.65,
        emptyInsertThreshold: 12,
        onStart: (event) => {
            // Where the row has to go back to: its index is not enough when it moved up inside its own list.
            originalNext = event.item.nextElementSibling;
        },
        onMove: (event) => {
            const target = event.to as HTMLElement;

            if (event.dragged.contains(target)) {
                return false;
            }

            const listDepth = Number(target.dataset.depth ?? 0);
            const height = Number((event.dragged as HTMLElement).dataset.subtreeHeight ?? 0);
            const allowed = listDepth + height + 1 <= props.maxDepth;

            // Depth feedback: outline the list that refuses the drop.
            if (deniedList !== target) {
                clearDenied();
            }

            if (!allowed) {
                target.classList.add('content-pages-tree-denied');
                deniedList = target;
            }

            return allowed;
        },
        onEnd: (event) => {
            clearDenied();

            if (event.oldIndex === event.newIndex && event.from === event.to) {
                return;
            }

            const rows = Array.from(event.to.children)
                .filter((child): child is HTMLElement => child instanceof HTMLElement && !!child.dataset.key);
            // Siblings before the dragged row in the target list = its index once it is out of the data.
            const index = rows.indexOf(event.item as HTMLElement);
            const key = (event.item as HTMLElement).dataset.key!;
            const parentKey = (event.to as HTMLElement).dataset.parentKey || null;

            // The data decides: put the row back where Vue expects it, then let the parent mutate the tree.
            event.from.insertBefore(event.item, originalNext);
            emit('move', { key, parentKey, index });
        },
    });
});

onBeforeUnmount(() => sortable?.destroy());

const typeIcons: Record<MenuNode['type'], string> = {
    link: 'link',
    page: 'globe',
    product: 'box',
    collection: 'folder',
};

const firstTitle = (node: MenuNode): string | undefined => {
    const titles = node.target?.title;

    return titles?.[props.defaultCode] ?? (titles ? Object.values(titles)[0] : undefined);
};

const effectiveLabel = (node: MenuNode): string => node.label[props.defaultCode] || firstTitle(node) || '';

const summary = (node: MenuNode): string =>
    node.type === 'link' ? (node.url[props.defaultCode] ?? Object.values(node.url)[0] ?? '') : (node.target?.hint ?? '');

const displayName = (node: MenuNode): string => effectiveLabel(node) || t('content-pages::pages.menu_no_label');

const urlUnsafe = (node: MenuNode): boolean =>
    Object.values(node.url).some((value) => value !== '' && !looksSafeUrl(value));

const rowErrors = (node: MenuNode): string[] => props.errors[node.key] ?? [];
</script>

<template>
    <div
        ref="listEl"
        role="list"
        class="menu-tree-list"
        :data-parent-key="parentKey ?? ''"
        :data-depth="depth"
        :class="parentKey === null ? '' : 'content-pages-tree-nested'"
    >
        <div
            v-for="node in nodes"
            :key="node.key"
            role="listitem"
            class="content-pages-menu-item"
            :data-key="node.key"
            :data-subtree-height="subtreeHeight(node)"
        >
            <div
                class="content-pages-menu-row flex items-center gap-2 px-3 py-2 border-b border-line bg-surface min-w-0"
                :class="rowErrors(node).length ? 'content-pages-menu-row-error' : ''"
            >
                <span
                    class="menu-drag-handle cursor-grab active:cursor-grabbing text-ink-400 hover:text-ink-700"
                    :title="t('content-pages::pages.menu_drag_item', { label: displayName(node) })"
                >
                    <Icon name="grip" cls="sm" aria-hidden="true" />
                </span>
                <button
                    v-if="node.children.length"
                    type="button"
                    class="inline-flex items-center justify-center w-4 h-4 text-ink-500 hover:text-ink-900 transition-transform"
                    :class="collapsed.has(node.key) ? '' : 'rotate-90'"
                    :aria-expanded="!collapsed.has(node.key)"
                    :aria-label="`${collapsed.has(node.key) ? t('content-pages::pages.expand') : t('content-pages::pages.collapse')}: ${displayName(node)}`"
                    @click="emit('toggle-collapse', node.key)"
                ><Icon name="chevRight" cls="sm" /></button>
                <span v-else class="w-4 h-4" />

                <span class="content-pages-menu-chip" :title="t(`content-pages::pages.type_${node.type}`)">
                    <Icon :name="typeIcons[node.type]" cls="sm" aria-hidden="true" />
                    <span class="hidden sm:inline">{{ t(`content-pages::pages.type_${node.type}`) }}</span>
                </span>

                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-medium" :class="effectiveLabel(node) ? 'text-ink-900' : 'text-ink-400'">{{ displayName(node) }}</span>
                    <span v-if="summary(node)" class="block truncate font-mono text-[11px] text-ink-500">{{ summary(node) }}</span>
                </span>

                <span
                    v-if="checkCode && isMissingLanguage(node, checkCode)"
                    class="content-pages-missing-chip"
                    data-testid="menu-missing-language"
                    :title="t('content-pages::pages.menu_missing_tooltip', { language: checkCode.toUpperCase() })"
                >{{ t('content-pages::pages.menu_missing_chip', { language: checkCode.toUpperCase() }) }}</span>
                <StatusBadge v-if="node.target?.state === 'missing'" tone="warn" dot>{{ t('content-pages::pages.menu_target_missing_badge') }}</StatusBadge>
                <StatusBadge v-else-if="node.target?.state === 'unpublished'" tone="warn" dot>{{ t('content-pages::pages.menu_target_unpublished_badge') }}</StatusBadge>
                <span v-if="node.new_tab" class="text-ink-500" :title="t('content-pages::pages.menu_open_new_tab')">
                    <Icon name="externalLink" cls="sm" aria-hidden="true" />
                    <span class="sr-only">{{ t('content-pages::pages.menu_open_new_tab') }}</span>
                </span>
                <button
                    type="button"
                    class="inline-flex items-center justify-center w-6 h-6 rounded text-ink-500 hover:text-ink-900 hover:bg-surface-2"
                    :aria-expanded="expanded.has(node.key)"
                    :aria-label="t('content-pages::pages.menu_edit_item', { label: displayName(node) })"
                    :title="t('content-pages::pages.menu_edit_item', { label: displayName(node) })"
                    @click="emit('toggle-edit', node.key)"
                ><Icon name="edit" cls="sm" /></button>
                <button
                    type="button"
                    class="inline-flex items-center justify-center w-6 h-6 rounded text-ink-500 hover:text-danger hover:bg-surface-2"
                    :aria-label="t('content-pages::pages.menu_remove_item', { label: displayName(node) })"
                    :title="t('content-pages::pages.menu_remove_item', { label: displayName(node) })"
                    @click="emit('remove', node.key)"
                ><Icon name="trash" cls="sm" /></button>
            </div>

            <div v-if="expanded.has(node.key)" class="content-pages-menu-editor px-3 py-3 border-b border-line bg-surface-2">
                <div class="space-y-4">
                    <div>
                        <FieldLabel :hint="node.type === 'link' ? undefined : t('content-pages::pages.menu_inherits_title')">{{ t('content-pages::pages.menu_link_label') }}</FieldLabel>
                        <TranslatedField
                            :model-value="node.label"
                            :languages="languages"
                            :placeholder="node.type === 'link' ? undefined : firstTitle(node)"
                            :invalid="rowErrors(node).length > 0"
                            @update:model-value="emit('update-node', { key: node.key, patch: { label: $event } })"
                        />
                    </div>
                    <div v-if="node.type === 'link'">
                        <FieldLabel>{{ t('content-pages::pages.menu_link_url') }}</FieldLabel>
                        <TranslatedField
                            :model-value="node.url"
                            :languages="languages"
                            placeholder="/path, https://, mailto:"
                            :invalid="urlUnsafe(node)"
                            @update:model-value="emit('update-node', { key: node.key, patch: { url: $event } })"
                        />
                        <p v-if="urlUnsafe(node)" class="mt-1 text-[11px] text-danger">{{ t('content-pages::pages.menu_link_url_unsafe') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Toggle :on="node.new_tab" :aria-label="t('content-pages::pages.menu_open_new_tab')" @toggle="emit('update-node', { key: node.key, patch: { new_tab: !node.new_tab } })" />
                        <span class="text-[12.5px] text-ink-700">{{ t('content-pages::pages.menu_open_new_tab') }}</span>
                    </div>
                </div>
            </div>
            <ul v-if="rowErrors(node).length" class="px-3 py-1.5 border-b border-line bg-surface" role="alert">
                <li v-for="message in rowErrors(node)" :key="message" class="text-[11px] text-danger">{{ message }}</li>
            </ul>

            <MenuTree
                v-show="!collapsed.has(node.key)"
                :nodes="node.children"
                :parent-key="node.key"
                :depth="depth + 1"
                :max-depth="maxDepth"
                :languages="languages"
                :default-code="defaultCode"
                :errors="errors"
                :collapsed="collapsed"
                :expanded="expanded"
                :check-code="checkCode"
                @move="emit('move', $event)"
                @remove="emit('remove', $event)"
                @toggle-collapse="emit('toggle-collapse', $event)"
                @toggle-edit="emit('toggle-edit', $event)"
                @update-node="emit('update-node', $event)"
            />
        </div>
    </div>
</template>
