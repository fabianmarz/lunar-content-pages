<script setup lang="ts">
import { computed, provide, ref, toRaw, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import {
    Breadcrumbs,
    Button,
    ConfirmDialog,
    DatePicker,
    FieldLabel,
    PageHeader,
    PageZone,
    Flag,
    Select,
    SideCard,
    StatusBadge,
    TextInput,
    type BreadcrumbItem,
} from '@lunarphp/panel';
import BlockEditor from '../components/BlockEditor.vue';
import BlockFields from '../components/BlockFields.vue';
import Section from '../components/Section.vue';
import TranslatedField from '../components/TranslatedField.vue';
import UrlSlugs, { type UrlRow } from '../components/UrlSlugs.vue';
import { missingPageLanguages, regionForLanguage, withTranslation, type LanguageOption, type Translations } from '../translations';

interface Block {
    id: string;
    type: string;
    enabled: boolean;
    data: Record<string, unknown>;
}

interface ParentOption {
    id: number;
    depth: number;
    label: string;
    paths: Record<string, string>;
    disabled: boolean;
}

interface PageForm {
    id: number;
    title: Translations;
    slug: Translations;
    parent_id: number | null;
    paths: Record<string, string>;
    child_count?: number;
    status: 'draft' | 'published';
    published_at: string | null;
    blocks: Record<string, Block[]>;
    hero?: Record<string, Record<string, unknown>>;
}

const props = defineProps<{
    page: PageForm | null;
    parentOptions: ParentOption[];
    initialParentId?: number | null;
    media: Record<number, { id: number; url: string; original_url?: string; name: string }>;
    blockTypes: Record<
        string,
        {
            label: string;
            icon: string;
            editor?: string | null;
            fields: { key: string; type: string; label: string; required?: boolean; cols?: number }[];
            defaults: Record<string, unknown>;
        }
    >;
    heroSchema: { fields: { key: string; type: string; label: string; required?: boolean; cols?: number }[]; defaults: Record<string, unknown> };
    languages: LanguageOption[];
    pageUrls?: UrlRow[];
    urls: {
        store?: string;
        urlsStore?: string;
        update?: string;
        destroy?: string;
        media?: string;
        mediaPicker?: string | null;
        mediaLibraryUpload?: string | null;
        index: string;
    };
}>();

const isEdit = computed(() => props.page !== null);
const confirmingDelete = ref(false);

const form = useForm({
    title: props.page?.title ?? {},
    slug: props.page?.slug ?? {},
    parent_id: props.page?.parent_id ?? props.initialParentId ?? null,
    status: props.page?.status ?? 'draft',
    published_at: props.page?.published_at ?? '',
    blocks: props.page?.blocks ?? {},
    hero: props.page?.hero ?? {},
});

// The content has its own language switch: every language keeps a separate
// block list, so translations can differ in structure, not just text.
const contentLocale = ref(props.languages.find((language) => language.default)?.code ?? props.languages[0]?.code ?? 'en');

// Every language owns a hero; make sure the one being edited exists so the
// field renderer has an object to write into.
watch(
    contentLocale,
    (locale) => {
        if (!form.hero[locale]) {
            form.hero = { ...form.hero, [locale]: structuredClone(props.heroSchema.defaults) };
        }
    },
    { immediate: true },
);

const heroErrors = computed<Record<string, string>>(() => {
    const prefix = `hero.${contentLocale.value}.`;

    return Object.fromEntries(
        Object.entries(form.errors)
            .filter(([key]) => key.startsWith(prefix))
            .map(([key, value]) => [key.slice(prefix.length), value as string]),
    );
});

provide('contentMedia', {
    media: props.media,
    uploadUrl: props.urls.media,
    pickerUrl: props.urls.mediaPicker,
    libraryUploadUrl: props.urls.mediaLibraryUpload,
});

const blocks = computed({
    get: () => form.blocks[contentLocale.value] ?? [],
    set: (value: Block[]) => (form.blocks = { ...form.blocks, [contentLocale.value]: value }),
});

const defaultLocale = computed(() => props.languages.find((language) => language.default)?.code ?? props.languages[0]?.code ?? 'en');

const canCopyFromDefault = computed(
    () => contentLocale.value !== defaultLocale.value && (form.blocks[defaultLocale.value]?.length ?? 0) > 0,
);

// Starts a translation from the default language's blocks, with fresh ids.
const copyFromDefault = (): void => {
    blocks.value = (form.blocks[defaultLocale.value] ?? []).map((block) => ({
        ...structuredClone(toRaw(block)),
        id: crypto.randomUUID(),
    }));
};

// Validation errors are keyed per language (`title.en`); surface the first.
const fieldError = (field: 'title' | 'slug'): string | undefined =>
    form.errors[field] ?? Object.entries(form.errors).find(([key]) => key.startsWith(`${field}.`))?.[1];

const setParent = (value: string | number | null): void => {
    form.parent_id = value === null || value === '' ? null : Number(value);
};

// Preview of the public path per language. The server computes the real one
// (per-segment fallback to the default language, a top-level `home` is `/`).
const previewPath = (code: string): string | null => {
    const segment = slugFor(code) || slugFor(defaultLocale.value);

    if (!segment) {
        return null;
    }

    const parent = props.parentOptions.find((option) => option.id === form.parent_id);
    const parentPath = parent ? (parent.paths?.[code] ?? '') : '';
    const own = !parent && segment === 'home' ? '' : segment;

    return [parentPath, own].filter(Boolean).join('/');
};

// An existing page's slugs are its Lunar url rows (edited in the URL slugs card, saved at once):
// the row of a language is its default one, else the oldest. A new page still holds them in the form.
const storedSlug = (code: string): string => {
    const rows = (props.pageUrls ?? []).filter((url) => url.language_code === code);

    return (rows.find((url) => url.default) ?? rows[0])?.slug ?? '';
};

const slugFor = (code: string): string => (isEdit.value ? storedSlug(code) : (form.slug[code] ?? ''));

// The slug input sits behind the parent's public path per language, like the product URL prefix.
const parentPrefix = (code: string): string => {
    const parent = props.parentOptions.find((option) => option.id === form.parent_id);
    const parentPath = parent?.paths?.[code] ?? '';

    return parentPath ? `/${parentPath}/` : '/';
};

const setSlug = (code: string, value: string): void => {
    form.slug = withTranslation(form.slug, code, value);
};

// Number of languages that carry a slug of their own.
const slugCount = computed(() => props.languages.filter((language) => !!form.slug[language.code]).length);

const formatPath = (path: string): string => '/' + path;

// Languages (default excluded) without a title. Display only: saving is never blocked.
const missingLanguages = computed(() => missingPageLanguages(form.title, props.languages));

// Languages (default first) whose stored public path differs from the preview.
// Only a published page has a live URL that can break.
const changedUrls = computed(() => {
    if (!isEdit.value || props.page?.status !== 'published') {
        return [];
    }

    return props.languages
        .toSorted((a, b) => Number(!!b.default) - Number(!!a.default))
        .map((language) => ({
            code: language.code,
            from: props.page?.paths?.[language.code] ?? '',
            to: previewPath(language.code),
        }))
        .filter((row) => row.to !== null && row.to !== row.from) as { code: string; from: string; to: string }[];
});

const displayTitle = computed(() => props.page?.title?.[defaultLocale.value] ?? Object.values(props.page?.title ?? {})[0]);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { label: 'Content' },
    { label: 'Pages', href: props.urls.index },
    { label: displayTitle.value || 'New page', current: true },
]);

const statusOptions = [
    { value: 'draft', label: 'Draft', tone: 'warn' },
    { value: 'published', label: 'Published', tone: 'sage' },
] as const;

const submit = (): void => {
    if (isEdit.value) {
        form.transform(({ slug: _slug, ...data }) => data).put(props.urls.update!);
    } else {
        form.post(props.urls.store!);
    }
};

const destroy = (): void => {
    router.delete(props.urls.destroy!, { preserveScroll: true });
};
</script>

<template>
    <div class="contents">
        <Breadcrumbs :items="breadcrumbs">
            <template #actions>
                <Button type="submit" form="content-pages-page-form" :disabled="form.processing">
                    {{ isEdit ? 'Save changes' : 'Create page' }}
                </Button>
            </template>
        </Breadcrumbs>

        <PageHeader :title="displayTitle || 'New page'">
            <template #description>
                <div class="flex gap-2 items-center flex-wrap">
                    <StatusBadge :tone="form.status === 'published' ? 'sage' : 'warn'" dot>
                        {{ form.status === 'published' ? 'Published' : 'Draft' }}
                    </StatusBadge>
                    <template v-if="page?.paths?.[defaultLocale] !== undefined || page?.slug?.[defaultLocale]">
                        <span class="text-ink-500">·</span>
                        <span class="font-mono">{{ formatPath(page?.paths?.[defaultLocale] ?? page?.slug?.[defaultLocale] ?? '') }}</span>
                    </template>
                </div>
            </template>
            <template #actions>
                <Button
                    v-if="isEdit"
                    icon="trash"
                    class="!text-danger"
                    :disabled="form.processing"
                    @click="confirmingDelete = true"
                >
                    Delete
                </Button>
            </template>
        </PageHeader>

        <div class="px-4 sm:px-5 lg:px-7 max-w-[1400px] w-full mx-auto pt-5 pb-7">
            <PageZone region="main" position="before" :page="page" />

            <form id="content-pages-page-form" @submit.prevent="submit">
                <div class="flex flex-col gap-8 lg:grid lg:grid-cols-[minmax(0,1fr)_320px]">
                    <div class="min-w-0">
                        <Section title="Details">
                            <template #desc>The page title shown in the panel and on the storefront.</template>
                            <div>
                                <FieldLabel>Title</FieldLabel>
                                <TranslatedField v-model="form.title" :languages="languages" :invalid="!!fieldError('title')" />
                                <p v-if="fieldError('title')" class="mt-1 text-[11px] text-danger">{{ fieldError('title') }}</p>
                            </div>
                        </Section>

                        <div
                            v-if="changedUrls.length"
                            role="status"
                            data-testid="url-change-warning"
                            class="mt-6 rounded-lg border border-warn-border bg-warn-soft px-3 py-2 text-[12px] text-warn-ink"
                        >
                            <span>The URL changes from <span class="font-mono">{{ formatPath(changedUrls[0].from) }}</span> to <span class="font-mono">{{ formatPath(changedUrls[0].to) }}</span>. Existing links will break, no redirect is created.</span>
                            <span v-if="changedUrls.length > 1"> and {{ changedUrls.length - 1 }} more {{ changedUrls.length - 1 === 1 ? 'language' : 'languages' }}.</span>
                        </div>
                        <UrlSlugs
                            v-if="isEdit && pageUrls && urls.urlsStore"
                            :urls="pageUrls"
                            :languages="languages"
                            :store-url="urls.urlsStore"
                            :prefix-for="parentPrefix"
                        />

                        <Section v-else title="URL slugs">
                            <template #desc>{{ slugCount }} {{ slugCount === 1 ? 'slug' : 'slugs' }} · leave a slug empty to derive it from the title</template>
                            <div class="border border-line rounded-lg overflow-x-auto bg-surface" data-testid="slug-table">
                                <table class="w-full min-w-[520px] border-collapse">
                                    <thead>
                                        <tr>
                                            <th class="w-[96px] pl-4 text-left py-2.5 px-3 text-[11px] font-medium text-ink-500 tracking-wider bg-surface-2 border-b border-line">Language</th>
                                            <th class="text-left py-2.5 px-3 text-[11px] font-medium text-ink-500 tracking-wider bg-surface-2 border-b border-line">Slug &amp; preview</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="language in languages" :key="language.code" class="last:[&_td]:border-b-0">
                                            <td class="pl-4 whitespace-nowrap align-top pt-3.5 pb-2.5 px-3 border-b border-line">
                                                <span class="inline-flex items-center gap-1.5">
                                                    <Flag :code="regionForLanguage(language.code)" class="text-[13px]" />
                                                    <span class="font-mono text-[11.5px] text-ink-700">{{ language.code }}</span>
                                                </span>
                                            </td>
                                            <td class="align-top py-2 px-3 border-b border-line">
                                                <TextInput
                                                    :model-value="form.slug[language.code] ?? ''"
                                                    mono
                                                    :invalid="!!fieldError('slug')"
                                                    placeholder="e.g. imprint"
                                                    :aria-label="`${language.code} slug`"
                                                    @update:model-value="setSlug(language.code, $event)"
                                                >
                                                    <template #prefix>{{ parentPrefix(language.code) }}</template>
                                                </TextInput>
                                                <div v-if="previewPath(language.code)" class="font-mono text-[11px] text-ink-500 mt-1 break-all" data-testid="path-preview">{{ formatPath(previewPath(language.code) ?? '') }}</div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <p v-if="fieldError('slug')" class="mt-1 text-[11px] text-danger">{{ fieldError('slug') }}</p>
                            <div v-if="missingLanguages.length" class="mt-2 flex items-center gap-2 text-[11.5px] text-ink-500" data-testid="missing-languages">
                                <span v-for="code in missingLanguages" :key="code" class="content-pages-missing-chip font-mono uppercase">{{ code }}</span>
                                <span>Missing translation: {{ missingLanguages.map((code) => code.toUpperCase()).join(', ') }}. The storefront shows the default language instead.</span>
                            </div>
                            <p v-if="page?.child_count" class="mt-2 text-[11.5px] text-ink-500">
                                {{ page.child_count }} sub-{{ page.child_count === 1 ? 'page' : 'pages' }} will move with this page.
                            </p>
                        </Section>

                        <PageZone region="details" position="after" :page="page" />

                        <Section title="Content">
                            <template #desc>Compose the page from blocks. Drag to reorder, toggle a block to keep it as draft.</template>
                            <template #actions>
                                <Button v-if="canCopyFromDefault" size="sm" @click="copyFromDefault">
                                    Copy from {{ defaultLocale.toUpperCase() }}
                                </Button>
                                <select
                                    v-if="languages.length > 1"
                                    v-model="contentLocale"
                                    class="h-[22px] px-1 border border-line-strong rounded-md bg-surface-2 text-[10.5px] font-mono uppercase tracking-wide text-ink-700 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-sage/35"
                                    aria-label="Language"
                                >
                                    <option v-for="language in languages" :key="language.code" :value="language.code" :title="language.name ?? language.code">
                                        {{ language.code.toUpperCase() }}{{ missingLanguages.includes(language.code) ? ' (missing)' : '' }}
                                    </option>
                                </select>
                            </template>
                            <div class="mb-4 rounded-xl border border-line bg-surface p-3" data-testid="hero-editor">
                                <p class="mb-2 text-[12.5px] font-medium text-ink-900">Hero</p>
                                <BlockFields :key="'hero-' + contentLocale" :fields="heroSchema.fields" :data="form.hero[contentLocale] ?? {}" :errors="heroErrors" />
                            </div>
                            <BlockEditor :key="contentLocale" v-model="blocks" :block-types="blockTypes"
                                :locale="contentLocale" :errors="form.errors" :media="media"
                                :media-upload-url="urls.media"
                                :media-picker-url="urls.mediaPicker"
                                :media-library-upload-url="urls.mediaLibraryUpload"
                            />
                            <p v-if="form.errors.blocks" class="mt-1 text-[11px] text-danger">{{ form.errors.blocks }}</p>
                        </Section>

                        <PageZone region="content" position="after" :page="page" />

                        <PageZone region="main" position="after" :page="page" />
                    </div>

                    <aside>
                        <div class="lg:sticky lg:top-[60px] flex flex-col gap-4">
                            <PageZone region="sidebar" position="before" :page="page" />

                            <SideCard title="Publication">
                                <div class="grid grid-flow-col auto-cols-fr gap-1 p-1 bg-surface-2 border border-line rounded-lg" role="radiogroup">
                                    <button
                                        v-for="option in statusOptions"
                                        :key="option.value"
                                        type="button"
                                        role="radio"
                                        :aria-checked="option.value === form.status"
                                        :class="[
                                            'h-[28px] px-2 rounded-md text-[12px] font-medium transition-[background-color,color,box-shadow] duration-100',
                                            option.value === form.status
                                                ? option.tone === 'sage'
                                                    ? 'bg-sage-soft border border-sage-border text-sage-ink shadow-sm'
                                                    : 'bg-warn-soft border border-warn-border text-warn-ink shadow-sm'
                                                : 'text-ink-500 hover:text-ink-900 hover:bg-surface/60',
                                        ]"
                                        @click="form.status = option.value"
                                    >{{ option.label }}</button>
                                </div>
                                <div class="text-[11.5px] text-ink-500 mt-2.5">
                                    {{ form.status === 'published' ? 'Visible on the storefront.' : 'Hidden from the storefront. Only visible to staff.' }}
                                </div>
                                <div class="mt-3.5">
                                    <FieldLabel hint="Optional">Publish date</FieldLabel>
                                    <DatePicker v-model="form.published_at" :invalid="!!form.errors.published_at" />
                                    <p v-if="form.errors.published_at" class="mt-1 text-[11px] text-danger">
                                        {{ form.errors.published_at }}
                                    </p>
                                </div>
                            </SideCard>

                            <SideCard title="Hierarchy">
                                <FieldLabel hint="Leave empty for a top-level page">Parent</FieldLabel>
                                <Select :model-value="form.parent_id" :invalid="!!form.errors.parent_id" @update:model-value="setParent">
                                    <option :value="null">None (top level)</option>
                                    <option v-for="option in parentOptions" :key="option.id" :value="option.id" :disabled="option.disabled">
                                        {{ '— '.repeat(option.depth) }}{{ option.label }}
                                    </option>
                                </Select>
                                <p v-if="form.errors.parent_id" class="mt-1 text-[11px] text-danger">{{ form.errors.parent_id }}</p>
                            </SideCard>

                            <PageZone region="sidebar" position="after" :page="page" />
                        </div>
                    </aside>
                </div>
            </form>
        </div>

        <ConfirmDialog
            v-model:open="confirmingDelete"
            title="Delete page?"
            confirm-label="Delete"
            tone="danger"
            @confirm="destroy"
        >
            This permanently removes the page and its blocks.
        </ConfirmDialog>
    </div>
</template>
