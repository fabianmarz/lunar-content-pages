<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import Sortable from 'sortablejs';
import { Icon, StatusBadge } from '@lunarphp/panel';

export interface PageTreeNode {
    id: number;
    parent_id: number | null;
    title: string;
    slug: string;
    status_label: string;
    status_tone: 'sage' | 'warn';
    children: PageTreeNode[];
    subtree_height?: number;
}

export interface PageMove {
    id: number;
    parent_id: number | null;
    before_id?: number;
    after_id?: number;
}

const props = defineProps<{
    nodes: PageTreeNode[];
    parentId: number | null;
    depth: number;
    maxDepth: number;
    busy: boolean;
}>();

const { t } = useI18n();
const emit = defineEmits<{ move: [move: PageMove] }>();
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
        group: 'content-pages-page-tree',
        handle: '.page-drag-handle',
        animation: 150,
        ghostClass: 'opacity-40',
        fallbackOnBody: true,
        swapThreshold: 0.65,
        emptyInsertThreshold: 12,
        disabled: props.busy,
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
            const subtreeHeight = Number((event.dragged as HTMLElement).dataset.subtreeHeight ?? 0);
            const allowed = listDepth + subtreeHeight + 1 <= props.maxDepth;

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

            const items = Array.from(event.to.children)
                .filter((child): child is HTMLElement => child instanceof HTMLElement && !!child.dataset.id);
            const index = items.indexOf(event.item as HTMLElement);
            const next = items[index + 1];
            const previous = items[index - 1];

            const move = {
                id: Number((event.item as HTMLElement).dataset.id),
                parent_id: event.to.dataset.parentId ? Number(event.to.dataset.parentId) : null,
                ...(next ? { before_id: Number(next.dataset.id) } : {}),
                ...(!next && previous ? { after_id: Number(previous.dataset.id) } : {}),
            };

            // No optimistic UI: put the row back until the server-rendered tree reloads.
            event.from.insertBefore(event.item, originalNext);
            emit('move', move);
        },
    });
});

watch(() => props.busy, (busy) => sortable?.option('disabled', busy));

onBeforeUnmount(() => sortable?.destroy());
</script>

<template>
    <div ref="listEl" role="list" :data-parent-id="parentId ?? ''" :data-depth="depth" :class="parentId === null ? '' : 'content-pages-tree-nested'">
        <div v-for="node in nodes" :key="node.id" role="listitem" :data-id="node.id" :data-subtree-height="node.subtree_height ?? 0" class="page-tree-item">
            <div class="flex items-center gap-2 px-3 py-2 border-b border-line bg-surface min-w-0">
                <span
                    class="page-drag-handle cursor-grab active:cursor-grabbing text-ink-400 hover:text-ink-700"
                    :title="t('content-pages::pages.reorder_drag_handle', { title: node.title })"
                >
                    <Icon name="grip" cls="sm" aria-hidden="true" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-medium text-ink-900">{{ node.title }}</span>
                    <span class="block truncate font-mono text-[11px] text-ink-500">{{ node.slug }}</span>
                </span>
                <StatusBadge :tone="node.status_tone" dot>{{ node.status_label }}</StatusBadge>
            </div>
            <PageTreeSortable
                :nodes="node.children"
                :parent-id="node.id"
                :depth="depth + 1"
                :max-depth="maxDepth"
                :busy="busy"
                :style="{ minHeight: node.children.length ? undefined : '10px' }"
                @move="emit('move', $event)"
            />
        </div>
    </div>
</template>
