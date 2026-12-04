# Developing this package

Internals and setup for working on `lunar-content-pages` itself. If you are a
consumer looking to install the package or add blocks to your app, read the
[README](../README.md) instead.

## Setup

Develop against a host Lunar app by checking this repository out next to it and
wiring it with a `path` composer repository, so edits show up immediately:

```json
"repositories": [
    { "type": "path", "url": "../lunar-content-pages", "options": { "symlink": true } }
]
```

```bash
composer require fabianmarz/lunar-content-pages:dev-main
cd ../lunar-content-pages
npm install        # once, deps externalize against panel globals
npm run build      # produces build/ (committed, linked via lunar:panel:link)
npm run dev        # vite build --watch while editing JS
```

PHP formatting after changes: `vendor/bin/pint --dirty --format agent` from the
app root. The feature tests live in the host application (`tests/Feature/Content*`)
because they need a full Lunar panel; run them with `php artisan test --filter=Content`.

## Architecture

```
BlockRegistry (type => Block class)   PageController          BlockEditor.vue
┌─────────────────────┐   Inertia ┌───────────────┐        ┌──────────────────────────┐
│ 'cta' => CtaBlock   │ ─prop──▶  │ blockTypes    │ ────▶  │ insert menu, labels,     │
│ Block: label, icon  │           │  (schema)     │        │ defaults, card chrome    │
│   fields()/editor() │           └───────────────┘        └──────────┬───────────────┘
└─────────────────────┘                                               │ per block
                                            ┌─────────────────────────┴──────────────┐
                                            │ editor set? → customEditors[name]      │
                                            │ fields set? → BlockFields.vue          │
                                            │   → fieldTypes[field.type] adapter     │
                                            └────────────────────────────────────────┘
```

`PageRequest` derives validation from the same registry
(`blocks.{locale}.{i}.data.{key}`), so a field's rules live exactly once — in
its field class. Stored data shape is `{id, type, enabled, data}` per block,
nested under `pages.blocks` per locale. No data migration is needed when
adding a type.

## Pages index

The index is a server-driven Lunar table with the id `content.pages.index`. Other
add-ons can extend it (columns, filters, row and bulk actions) with a Panel
table extension registered for that id.

- **Bulk actions** post the selected ids to `panel.content.pages.bulk.publish`,
  `panel.content.pages.bulk.unpublish` and `panel.content.pages.bulk.destroy`. They are
  registered before the `pages/{page}` routes on purpose. A batch never aborts:
  pages that cannot be processed (for example a delete blocked by images used on
  other pages) are skipped and named in the result message.
- **View page** needs a `LunarContentPages\Contracts\StorefrontUrlResolver` binding in
  the host app (`url(string $path, ?string $locale): string`). Without a binding
  the action stays hidden. It is also hidden for drafts, which would 404.
- **Compiled bundle**: `build/` is committed. After changing any Vue file run
  `npm run build` in this repository and commit the result.
  `PagesBulkActionsToolbar.vue` is a copy of Lunar's toolbar, which the panel does
  not export yet.

## Page URL slugs

A page's slugs are Lunar `urls` rows (`element` = the page), the same data the
product URL slugs card edits. The edit page shows that card
(`components/UrlSlugs.vue`, a copy of the panel's markup because the panel does
not export its own) wired to `PageUrlController`, which writes through Lunar's
`CreatesUrl` / `UpdatesUrl` / `DeletesUrl` actions. Rows save at once, outside
the page's Save button.

- The page's `slug` map and `paths` are caches of those rows. `PageSlugSync`
  keeps them in step: url events refresh the cache, and assigning `slug`
  directly (create form, importers, tests) rewrites the rows.
- A page can carry several slugs per language like catalog records: the default
  row is canonical and the rest are aliases. The default language's last slug
  cannot be removed. Slugs — including aliases — stay unique among siblings of
  the same parent (`PagePlacement`), not globally per language as for products.
- Saving the editor without a `slug` key leaves the rows alone. A parent change
  is still checked against the stored slugs.
- Lunar's UrlSlugs card is not authoritative for nested slugs: its slug field
  forbids `/` and its preview prefix is hardcoded to the product route. Page
  slugs mirror its layout and alias behavior (language rows, prefix, preview)
  on public primitives, since the card itself is not exported to add-ons.

## Storefront links on catalog pages

The **View page** header button on product, brand and collection edit pages
opens the default-language storefront URL in the same tab through
`panel.content.storefront.view`. It is gated by the catalog permission of the
record type and hidden when the record has no public URL (drafts, no url row).
Per-language URLs are not listed separately: Lunar's URL slugs card already
shows each slug's storefront link.

- The package holds no URL logic. The host binds
  `LunarContentPages\Contracts\StorefrontUrlResolver`; `modelUrl(Model $model, ?string $locale)`
  returns the absolute URL or `null`. Hosts encode their policy there — which
  types are linkable, which states have no public page — by returning `null`.
- Disabling this package removes the button; the host's storefront routing is
  unaffected.

## Conventions that will bite you

- **Shared compiled CSS.** Add-ons share the panel's Tailwind build — a utility
  class only exists if the panel emitted it. `cols` therefore renders as inline
  `grid-column`, and genuinely new utilities go in the `<style>` injected by
  `addon.ts`. Check `getComputedStyle` or the injected stylesheet before
  inventing a class.
- **Public surface only.** Import panel pieces from `@lunarphp/panel` (the
  `ui.ts` barrel → `window.LunarPanelUI`). `RichTextEditor` is *not* exported —
  `RichTextField` wraps TipTap directly.
- **Externalized deps.** Vue, Inertia, vue-i18n and `@lunarphp/panel` resolve
  to panel globals — never bundle them. `@tiptap/*` is a dev dependency of this package and is bundled into it.
- **Reactivity is direct mutation.** Field adapters emit `update:modelValue`;
  `BlockFields` writes `data[field.key]` on the form's reactive object. No
  per-block emit wiring — keep it that way.
- **Formatting.** Declaration arrays one key per line — Pint accepts
  single-line arrays but they don't diff or read well.
