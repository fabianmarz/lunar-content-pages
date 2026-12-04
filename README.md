# Lunar content pages

Block-based content pages for the [Lunar](https://lunarphp.com) 2 admin panel:
translatable, nestable pages with publish workflow, navigation menus and a
schema-driven block editor. A PHP declaration produces the insert-menu entry,
the rendered inputs, the defaults and the validation rules, so most new block
types need zero JavaScript.

The package covers the admin side only. Rendering pages on a storefront is up
to your application (`Page::blocksFor()` and `Rendering\PageRenderer` give you
the data) — see [docs/consuming-the-api.md](docs/consuming-the-api.md) for the
read API: finding pages by localized path, render data shapes, menu trees and
exposing them as JSON. Media library and forms are separate add-ons; this
package works without them.

Compatibility: Lunar `2.0.0-beta.2` (`lunarphp/core` and `lunarphp/panel`
`^2.0.0-beta.2`), PHP 8.3+.

## Screenshots

| Pages index | Schema-driven block editor | Insert menu |
|---|---|---|
| ![Pages index](docs/screenshots/pages-index.png) | ![Block editor — fields rendered from the PHP schema](docs/screenshots/block-editor.png) | ![Block insert menu](docs/screenshots/block-insert-menu.png) |

## Installation

This is an add-on for the Lunar 2 admin panel, not a standalone app. The
package isn't on Packagist yet, so point composer at the repository first:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/fabianmarz/lunar-content-pages" }
]
```

```bash
composer require fabianmarz/lunar-content-pages:dev-main
php artisan migrate           # pages, menus and navigation items
php artisan lunar:panel:link  # symlinks the compiled bundle into public/vendor/lunar-panel/content-pages
```

`ContentPagesServiceProvider` is auto-discovered. It registers the panel
section, routes under `/panel/content`, translations (`content-pages::pages.*`)
and migrations. Pages and Menus appear under **Content** in the panel
navigation, gated by the `content:manage-pages` permission (seeded for the staff
guard by the migration). The frontend bundle ships prebuilt, so consumers need
no npm step.

## Integration points

- **Storefront URLs (optional).** Bind `LunarContentPages\Contracts\StorefrontUrlResolver`
  to turn page paths and catalog models into public URLs. Without a binding,
  pages expose no storefront link and menu items that point at pages or catalog records resolve to no URL (custom link items still work).
- **Custom blocks.** Register from any service provider's `boot()`:
  `BlockRegistry::register('partner', PartnerBlock::class)`. Built in:
  rich text, hero, image, call to action, gallery. Every block is optional and
  editor-ordered; the package imposes no fixed page structure.
- **Media (optional).** Image fields use Lunar core's media handling. When the
  media library add-on is installed, its picker is offered in the editor.
- **Forms (optional).** The forms add-on registers its own block type on the
  registry. This package has no dependency on it.
- **Disable switch.** `CONTENT_PAGES_ENABLED=false` hides the editing UI
  (panel navigation, routes, editor bundle) without touching the data layer —
  models, rendering and storefront consumers keep working, so nothing is
  unpublished.

## Development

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

## Adding a block (pure PHP)

A block is a plain PHP class in **your** application or add-on — you never edit
this package. Put it anywhere composer autoloads; in a Laravel app
`app/ContentPages/Blocks/` is a good home:

```php
namespace App\ContentPages\Blocks;

use LunarContentPages\Blocks\Block;
use LunarContentPages\Fields\Select;
use LunarContentPages\Fields\Text;
use LunarContentPages\Fields\Textarea;

class QuoteBlock extends Block
{
    public function label(): string
    {
        return 'Quote';
    }

    public function icon(): string
    {
        return 'fileText';
    }

    public function fields(): array
    {
        return [
            Textarea::make('text', 'Quote')
                ->required()
                ->cols(2),
            Text::make('cite', 'Citation')
                ->cols(1)
                ->rules(['max:120']),
            Select::make('variant', 'Style')
                ->required()
                ->cols(1)
                ->options([
                    ['label' => 'Default', 'value' => 'default'],
                    ['label' => 'Highlight', 'value' => 'highlight'],
                ]),
        ];
    }
}
```

Register it in any service provider's `boot()` — `AppServiceProvider` is fine:

```php
use LunarContentPages\Blocks\BlockRegistry;

public function boot(): void
{
    BlockRegistry::register('quote', \App\ContentPages\Blocks\QuoteBlock::class);
}
```

That is the whole job: the type appears in the insert menu, renders inputs,
seeds defaults and validates — no Vue changes. Registration is just a
class-string lookup, so the block class can live in the host app or in any
add-on package you control. (Inside *this* repository, `src/Blocks/` is where
the built-in types live — treat those as examples, not the place for yours.) `icon` must be one of the names
in the panel `Icon.vue`'s `ICONS` map (closed set — `fileText`, `image`,
`link`, `type`, `flag`, `palette`, …); unknown names render nothing.

### Field builder API

`Field::make(key, label)` starts every field; each method returns the field
for chaining:

| Method       | Effect |
|--------------|--------|
| `required()` | `required` vs `nullable` in derived rules; asterisk in the UI |
| `cols(int)`  | Columns in the 2-column grid: `1` = half width, `2` = full (default) |
| `rules([])`  | Extra Laravel rules merged after the type's base |
| `default($v)`| Initial value for new blocks (falls back to the type's implicit default) |
| `config([])` | Type-specific config shipped to the renderer |
| `options([])`| `Select` only — options list, also feeds `Rule::in` |

### Built-in field types

| Type       | PHP class          | Renders     | Base rule | Notes |
|------------|--------------------|-------------|-----------|-------|
| `text`     | `Fields\Text`      | TextInput   | `string`  | |
| `url`      | `Fields\Url`       | TextInput (`type=url`) | `string` | |
| `number`   | `Fields\Number`    | TextInput (`type=number`) | `numeric` | empty → `null`, else coerced to `Number` |
| `textarea` | `Fields\Textarea`  | Textarea    | `string`  | |
| `select`   | `Fields\Select`    | Select      | `Rule::in(options)` | options via `->options()` |
| `toggle`   | `Fields\Toggle`    | Toggle      | `boolean` | |
| `richtext` | `Fields\RichText`  | TipTap editor | `string` | stores HTML |

Validation is derived as `[required|nullable, <base>, ...custom rules]` — the
`cta` type's `['required', 'string', 'max:255']` is a derived example.

## Custom block editor (escape hatch)

When a block needs behavior a schema can't express (the built-in `image` block
needs a media picker), override `editor()` and keep verbatim
`rules()`/`defaults()`:

```php
class ImageBlock extends Block
{
    public function label(): string { return 'Image'; }
    public function icon(): string { return 'image'; }
    public function editor(): ?string { return 'image'; } // component name, resolved in JS

    public function rules(): array { /* ... */ }
    public function defaults(): array { /* ... */ }
}
```

The named component is resolved lazily at render time in two places: this
package's internal editors, then `window.LunarContentPagesEditors`. Consumers
register theirs from **their own panel bundle** — never by editing this
package:

```js
// your add-on's resources/js/addon.js (or plain JS in the host app)
import MyEditor from './components/MyEditor.vue';

window.LunarContentPagesEditors = window.LunarContentPagesEditors || {};
window.LunarContentPagesEditors.myeditor = MyEditor;
```

Because lookups happen when a block renders — not when bundles execute — the
script order of sibling add-ons doesn't matter. Ship the bundle the same way
this package does: compile it with `@lunarphp/panel-vite-plugin` (IIFE sharing
the panel's Vue instance) and register it in your service provider:

```php
$this->app->make(PanelManager::class)->vite('my-addon', [
    'input' => 'resources/js/addon.js',
    'hotFile' => null,
    'buildDirectory' => 'vendor/lunar-panel/my-addon',
]);
```

Editor contract — see `components/blocks/ImageBlock.vue` for a full example:

```ts
defineProps<{
    data: Record<string, unknown>;            // block.data — write through v-model:data
    errors?: Record<string, string>;          // { fieldKey: message }, already scoped to this block
    media: Record<number, MediaRef>;          // resolved media for picker editors
    mediaUploadUrl?: string;
    mediaPickerUrl?: string | null;
    mediaLibraryUploadUrl?: string | null;
}>();

defineEmits<{ 'update:data': [value: ...] }>();
```

Update via `emit('update:data', {...props.data, alt: value})` — `BlockEditor`
binds `v-model:data`.

## Adding a field type

A field type is two halves: a PHP `Field` subclass living in **your** app or
add-on (same as blocks — anywhere composer autoloads) that owns `type()`, base
rules and default; and a Vue renderer shipped in your own panel bundle (see
"Custom block editor" above for how add-ons compile and register bundles).

1. Create the PHP side:

```php
use LunarContentPages\Fields\Field;

class Color extends Field
{
    public function type(): string
    {
        return 'color';
    }
    // baseRules() → ['string'] unless the type needs a different default.
}
```

2. Create a Vue component implementing the uniform contract:

```vue
<script setup lang="ts">
// the shape of a schema entry — copy this or re-declare it in your bundle:
interface BlockField {
    key: string;
    type: string;
    label?: string;
    config?: Record<string, unknown>;
}

defineProps<{
    field: BlockField;        // the schema entry: key, type, label, config…
    modelValue?: unknown;     // current data[field.key]
    invalid?: boolean;        // a validation error exists for this key
}>();

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
    <!-- normalize your input's props/events onto the contract -->
</template>
```

3. Register the renderer from your own panel bundle, same mechanism as custom
block editors — lazy lookup, so bundle order doesn't matter:

```js
import ColorField from './components/ColorField.vue';

window.LunarContentPagesFieldTypes = window.LunarContentPagesFieldTypes || {};
window.LunarContentPagesFieldTypes.color = ColorField;
```

4. Use it in any block: `Color::make('accent', 'Accent color')`.

(Inside this package the same lookups fall back to the internal `fieldTypes`
registry first — contributing a type to the package itself means registering
there instead of on the window object.)

`BlockField` lives in `components/fields/types.ts`; `fieldString()` there is
the shared `unknown → string` coercion for text-like inputs.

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

## Storefront links on catalog pages

Product, brand and collection edit pages get a **View page** header button
(opens the default-language storefront URL in the same tab through
`panel.content.storefront.view`). It is gated by the catalog permission of the
record type and hidden when the record has no public URL (drafts, no url row).
Per-language URLs are not listed separately: Lunar's URL slugs card already
shows each slug's storefront link.

- The package holds no URL logic. The host binds
  `LunarContentPages\Contracts\StorefrontUrlResolver`; `modelUrl(Model $model, ?string $locale)`
  returns the absolute URL or `null`. Without that binding the package cannot link at all.
- Which types are linkable is the host's policy (`storefront.linkable_types`).
  Brands are off by default because the Blade storefront has no brand route,
  so brand pages show no button until the host enables them.
- Lunar's UrlSlugs card is not authoritative for `produkt/...` slugs: its slug
  field forbids `/` and its `/products/` preview prefix is hardcoded. Page slugs
  mirror its layout and alias behavior (language rows, prefix, preview) on public
  primitives, since the card itself is not exported to add-ons.
- Disabling this package removes the button; storefront routing and
  `StorefrontUrl` in the host keep working.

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
- **Formatting.** Declaration arrays one key per line
  (`.ai/rules/packages.md`) — Pint accepts single-line arrays but they don't
  diff or read well.
