<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Breadcrumbs, Button, DataTable, PageEmpty, PageHeader, PageZone, Pagination } from '@lunarphp/panel';

interface MenuRow {
    id: number;
    name: string;
    handle: string;
    items_count: number;
    edit_url: string;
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

defineProps<{
    menus: Paginated<MenuRow>;
    tableActions: RowAction[];
    columns: { key: string; label: string; width?: string; type?: { name: string; options?: Record<string, unknown> } }[];
    urls: { index: string; create: string };
}>();

const { t } = useI18n();

const breadcrumbs = [
    { label: t('content-pages::pages.nav_group') },
    { label: t('content-pages::pages.nav_menus'), current: true },
];
</script>

<template>
    <div data-screen-label="Menus" class="contents">
        <Breadcrumbs :items="breadcrumbs" />

        <PageHeader :title="t('content-pages::pages.menus_title')" :description="t('content-pages::pages.menus_description')" icon="menu">
            <template #actions>
                <Link :href="urls.create">
                    <Button variant="primary" icon="plus">{{ t('content-pages::pages.new_menu') }}</Button>
                </Link>
            </template>
        </PageHeader>

        <div class="px-4 sm:px-5 lg:px-7 max-w-[1400px] w-full mx-auto pt-5 pb-7">
            <PageZone region="main" position="before" />

            <DataTable :columns="columns" :rows="menus.data" :row-to="(row) => row.edit_url as string" :row-actions="tableActions">
                <template #empty>
                    <PageEmpty :title="t('content-pages::pages.menus_empty_title')">
                        {{ t('content-pages::pages.menus_empty_description') }}
                    </PageEmpty>
                </template>

                <template #cell-handle="{ row }">
                    <span class="font-mono text-[12px] text-ink-500 truncate">{{ row.handle }}</span>
                </template>
            </DataTable>

            <div class="mt-4">
                <Pagination :meta="menus" />
            </div>

            <PageZone region="main" position="after" />
        </div>
    </div>
</template>
