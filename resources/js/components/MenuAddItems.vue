<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Button, Checkbox, FieldLabel, Icon, StatusBadge, TargetPickerDialog, TextInput, Toggle, type TargetOption } from '@lunarphp/panel';
import Section from './Section.vue';
import TranslatedField from './TranslatedField.vue';
import type { LanguageOption, Translations } from '../translations';
import { createLinkNode, createTargetNode, looksSafeUrl, type MenuNode } from '../menuTree';

export interface PageOption {
    id: number;
    depth: number;
    title: Translations;
    paths: Translations;
    status: 'draft' | 'published';
}

const props = defineProps<{
    pages: PageOption[];
    languages: LanguageOption[];
    defaultCode: string;
    targetSearchUrl: string;
}>();

const emit = defineEmits<{ add: [nodes: MenuNode[]] }>();

const { t } = useI18n();

const pageTitle = (page: PageOption): string => page.title[props.defaultCode] ?? Object.values(page.title)[0] ?? '';
const pagePath = (page: PageOption): string => {
    const path = page.paths[props.defaultCode] ?? Object.values(page.paths)[0];

    return path === undefined ? '' : `/${path}`;
};

// Pages: client-side filter and selection.
const search = ref('');
const selectedPages = ref<number[]>([]);

const visiblePages = computed(() => {
    const needle = search.value.trim().toLowerCase();

    if (needle === '') {
        return props.pages;
    }

    return props.pages.filter((page) =>
        [...Object.values(page.title), ...Object.values(page.paths)].some((value) => value.toLowerCase().includes(needle)),
    );
});

const setSelected = (id: number, checked: boolean): void => {
    selectedPages.value = checked ? [...selectedPages.value, id] : selectedPages.value.filter((selected) => selected !== id);
};

const addPages = (): void => {
    // Menu order follows the page list (tree order), not the order in which the boxes were ticked.
    const nodes = props.pages
        .filter((page) => selectedPages.value.includes(page.id))
        .map((page) =>
            createTargetNode('page', page.id, {
                title: page.title,
                state: page.status === 'published' ? 'ok' : 'unpublished',
                hint: pagePath(page) || null,
            }),
        );

    if (nodes.length > 0) {
        emit('add', nodes);
    }

    selectedPages.value = [];
};

// Products and collections through the panel's shared picker.
const pickerOpen = ref(false);

const addTargets = (targets: TargetOption[]): void => {
    const nodes = targets
        .filter((target) => target.kind === 'products' || target.kind === 'collections')
        .map((target) =>
            createTargetNode(target.kind === 'products' ? 'product' : 'collection', target.id, {
                title: { [props.defaultCode]: target.label },
                state: 'ok',
                hint: target.hint,
            }),
        );

    if (nodes.length > 0) {
        emit('add', nodes);
    }
};

// Custom link.
const linkLabel = ref<Translations>({});
const linkUrl = ref<Translations>({});
const linkNewTab = ref(false);

const linkUrlInvalid = computed(() => Object.values(linkUrl.value).some((value) => !looksSafeUrl(value)));
const canAddLink = computed(
    () => !!linkLabel.value[props.defaultCode] && !!linkUrl.value[props.defaultCode] && !linkUrlInvalid.value,
);

// This panel sits inside the menu form: Enter in its search or link fields must not save the whole menu.
const keepEnterOutOfTheForm = (event: KeyboardEvent): void => {
    if (event.target instanceof HTMLInputElement) {
        event.preventDefault();
    }
};

const addLink = (): void => {
    if (!canAddLink.value) {
        return;
    }

    emit('add', [createLinkNode(linkLabel.value, linkUrl.value, linkNewTab.value)]);
    linkLabel.value = {};
    linkUrl.value = {};
    linkNewTab.value = false;
};
</script>

<template>
    <div class="min-w-0 rounded-xl border border-line bg-surface px-4" @keydown.enter="keepEnterOutOfTheForm">
        <Section :title="t('content-pages::pages.menu_add_pages')">
            <TextInput v-model="search" clearable :placeholder="t('content-pages::pages.menu_search_pages')" :aria-label="t('content-pages::pages.menu_search_pages')">
                <template #prefix><Icon name="search" cls="sm" /></template>
            </TextInput>
            <div class="content-pages-menu-pages mt-2 border border-line rounded-lg" role="group" :aria-label="t('content-pages::pages.menu_add_pages')">
                <label
                    v-for="page in visiblePages"
                    :key="page.id"
                    class="flex items-center gap-2 py-1.5 pr-2 cursor-pointer hover:bg-surface-2"
                    :style="{ paddingLeft: `${8 + page.depth * 14}px` }"
                >
                    <Checkbox
                        :model-value="selectedPages.includes(page.id)"
                        :aria-label="pageTitle(page)"
                        @update:model-value="setSelected(page.id, $event)"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[12.5px] text-ink-900">{{ pageTitle(page) }}</span>
                        <span class="block truncate font-mono text-[11px] text-ink-500">{{ pagePath(page) }}</span>
                    </span>
                    <StatusBadge v-if="page.status === 'draft'" tone="warn" dot>{{ t('content-pages::pages.status_draft') }}</StatusBadge>
                </label>
                <p v-if="visiblePages.length === 0" class="px-3 py-3 text-[12px] text-ink-500">{{ t('content-pages::pages.menu_no_pages_match') }}</p>
            </div>
            <div class="mt-3">
                <Button size="sm" icon="plus" :disabled="selectedPages.length === 0" @click="addPages">
                    {{ t('content-pages::pages.menu_add_selected') }}<template v-if="selectedPages.length"> ({{ selectedPages.length }})</template>
                </Button>
            </div>
        </Section>

        <Section :title="t('content-pages::pages.menu_add_catalog')">
            <Button size="sm" icon="box" @click="pickerOpen = true">{{ t('content-pages::pages.menu_choose_targets') }}</Button>
            <TargetPickerDialog
                v-model:open="pickerOpen"
                :search-url="targetSearchUrl"
                bucket="menu"
                :kinds="['products', 'collections']"
                @add="addTargets"
            />
        </Section>

        <Section :title="t('content-pages::pages.menu_add_link')">
            <div class="space-y-4">
                <div>
                    <FieldLabel>{{ t('content-pages::pages.menu_link_label') }}</FieldLabel>
                    <TranslatedField v-model="linkLabel" :languages="languages" />
                </div>
                <div>
                    <FieldLabel>{{ t('content-pages::pages.menu_link_url') }}</FieldLabel>
                    <TranslatedField v-model="linkUrl" :languages="languages" placeholder="/path, https://, mailto:" :invalid="linkUrlInvalid" />
                    <p v-if="linkUrlInvalid" class="mt-1 text-[11px] text-danger">{{ t('content-pages::pages.menu_link_url_unsafe') }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <Toggle :on="linkNewTab" :aria-label="t('content-pages::pages.menu_open_new_tab')" @toggle="linkNewTab = !linkNewTab" />
                    <span class="text-[12.5px] text-ink-700">{{ t('content-pages::pages.menu_open_new_tab') }}</span>
                </div>
                <Button size="sm" icon="plus" :disabled="!canAddLink" @click="addLink">{{ t('content-pages::pages.menu_add_link_button') }}</Button>
            </div>
        </Section>
    </div>
</template>
