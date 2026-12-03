# Consuming the API

Lunar is headless-first: neither Lunar core nor this add-on ships an HTTP API
or a storefront. Content is accessed through a small PHP API — the `Page`
model, `Rendering\PageRenderer` and `Support\MenuResolver` — and your
application decides the delivery layer on top: Blade, Livewire, Inertia, or
JSON endpoints for a decoupled frontend. Everything the renderer and resolver
return is plain arrays, so JSON exposure is a one-line `response()->json()`.

This document covers the read side only. Writing pages and menus is the panel
editor's job; doing it programmatically means going through the same models
the editor uses (`Page`, `Menu`, `NavigationItem`).

## Finding pages

Pages are looked up by their localized public path, not by id or slug. The
`paths` column is a materialized `{language code: path}` map of the canonical
paths — ancestor slugs plus the page's own — refreshed automatically whenever
a slug, a parent or a language changes:

```php
use LunarContentPages\Models\Page;

$page = Page::query()
    ->where('status', 'published')
    ->where("paths->{$locale}", 'services/composite')
    ->first();
```

- One query, no ancestor walking at runtime. The JSON lookup is not backed by
  an index, which is fine for page tables (hundreds of rows, not millions);
  cache at the edge if your traffic says otherwise. Read paths off the column;
  recompute with `path($locale)` only when you deliberately want the current
  uncached value.
- The home page is the root page whose default-language slug is `home`; its
  path is the empty string `""` and its children are served without a prefix.
- `status` is the `PageStatus` enum (`draft` / `published`). Drafts are never
  matched by a well-behaved storefront query — they have no public URL.
- Only canonical paths are in `paths`. A page can carry alias slugs (extra
  Lunar `urls` rows), and an alias replaces just the leaf segment. Resolving
  an incoming alias to its canonical path — typically to 301-redirect — is
  application code: query `Lunar\Core\Models\Url` rows whose `element` is the
  page, then compare against the parent's canonical path. Nothing in the
  package does this for you.
- After bulk imports that bypass the model events, run
  `php artisan content-pages:rebuild-paths` to recompute the column.

## Rendering a page

`PageRenderer` turns a stored page into render-ready data: disabled blocks and
blocks of unregistered types are filtered out, media ids are resolved to file
arrays, and fields saved blank render with their default value:

```php
use LunarContentPages\Rendering\PageRenderer;

$data = (new PageRenderer)->render($page, $locale);
```

```php
[
    'title' => 'Composite materials',      // requested locale, else default language
    'blocks' => [
        ['id' => '…', 'type' => 'hero', 'data' => [/* … */]],
        ['id' => '…', 'type' => 'rich_text', 'data' => [/* … */]],
        ['id' => '…', 'type' => 'image', 'data' => [/* … */]],
    ],
]
```

Blocks render in exactly the order the editor chose. The package imposes no
fixed page structure: a hero is an ordinary optional block, not a required
first block, and a page may contain zero, one, or several hero blocks.

Media references render as a file array wherever they appear — block fields
and repeater rows:

```php
[
    'id' => 12,
    'url' => 'https://…/media/12/hero.jpg',   // public URL, ready for <img src>
    'path' => '12/hero.jpg',                   // path relative to the disk root
    'name' => 'hero.jpg',
    'alt' => '',                               // media custom property, not the block's alt field
]
```

### Block data shapes

`data` keys come from each block type's field schema; custom types registered
through `BlockRegistry` render with the same rules. The built-in types:

**`hero`**

```php
[
    'variant' => 'FullWidth',               // or ImageLeft
    'image' => [/* file array or null */],
    'headline' => 'We build composites',
    'lead' => '<p>Since 1998…</p>',         // HTML from the rich text editor
    'page_image' => [/* file array or null */],
]
```

**`rich_text`**

```php
['content' => '<h2>…</h2><p>…</p>']   // editor-authored HTML, output unescaped
```

**`image`** — the custom-editor block keeps its raw `media_id` and gains a
resolved `media` entry:

```php
[
    'media_id' => 12,
    'alt' => 'Shop front',
    'media' => [/* file array */],      // null when the file is gone
]
```

**`cta`**

```php
['label' => 'Contact us', 'url' => '/contact']
```

**`gallery`** — a repeater: rows under `images`, each row's media field
replaced by its file array:

```php
[
    'headline' => 'Impressions',
    'description' => '…',
    'images' => [
        ['media_id' => [/* file array */], 'alt' => '…'],
    ],
]
```

For schema-driven blocks the media field's stored id is *replaced* by the file
array under the same key (see `images` above); the `image` block is the one
exception because its editor is custom. `null` values mean the file was
deleted or never set — render defensively.

### Locale fallback

Every read falls back the same way: the requested locale first, then the
default language. Each language owns an independent block list, but until
content is entered for it the fallback applies — `render($page, 'de')` with no
German blocks returns the default language's list. Passing no locale uses
`app()->getLocale()`.

### Raw access

When the renderer is more than you need — feeding a search index, building a
sitemap — the model exposes the same data unresolved:

| Method | Returns |
| --- | --- |
| `blocksFor(?string $locale)` | Block list `[{id, type, enabled, data}]` with locale fallback; media still ids, disabled blocks included |
| `path(?string $locale)` | Canonical public path, e.g. `leistungen/verbund`; `""` for home |
| `url(?string $locale)` | Absolute storefront URL, or `null` for drafts and when no `StorefrontUrlResolver` is bound |
| `translate('title', $locale)` | Title in one language with default fallback |

`title`, `slug` and `blocks` are the raw `{language code: …}` maps if you read
the attributes directly — prefer the accessors, which apply the fallback chain
consistently.

## Menus

Menus are resolved by handle into a storefront-ready tree in a constant number
of queries (one per target kind present, not per item):

```php
use LunarContentPages\Support\MenuResolver;

$items = app(MenuResolver::class)->resolve('main', $locale);
```

```php
[
    [
        'label' => 'Services',
        'url' => 'https://shop.test/de/leistungen',
        'new_tab' => false,
        'children' => [/* same shape, up to 3 levels deep */],
    ],
]
```

- Items whose target is missing, unpublished or unlinkable are skipped
  together with their whole subtree — a draft page never leaks into
  navigation. Custom links with an unsafe URL (`javascript:`, control
  characters, …) are skipped the same way.
- Labels fall back per item: the item's own label in the locale → the target's
  title in the locale → the label in the default language → the target's title
  in the default language.
- URLs of page, product and collection items come from the host's
  `StorefrontUrlResolver` binding; they are absolute. Without a binding, only
  custom link items resolve. Custom link URLs are stored per language and fall
  back to the default language.
- A handle that doesn't exist resolves to `[]` — treat menus as optional
  content, not configuration.

## Storefront URLs

The package never owns URL logic. The host application binds
`LunarContentPages\Contracts\StorefrontUrlResolver` — one method for page
paths, one for catalog models:

```php
use LunarContentPages\Contracts\StorefrontUrlResolver;

$this->app->bind(StorefrontUrlResolver::class, fn () => new class implements StorefrontUrlResolver {
    public function url(string $path, ?string $locale = null): string
    {
        return 'https://shop.example/'.ltrim($path, '/');
    }

    public function modelUrl(Model $model, ?string $locale = null): ?string
    {
        // your catalog routing policy; null when the model has no public URL
    }
});
```

Everything downstream keys off this binding: `Page::url()`, menu item URLs,
the panel's **View page** actions. Returning `null` from `modelUrl` for a type
or state is how host policy (e.g. "brands have no public page") reaches menus
— those items simply don't render.

## Exposing JSON

Because the read API is already plain arrays, a JSON API for a decoupled
frontend is a thin controller over the same calls. A minimal version:

```php
use Illuminate\Support\Facades\Route;
use LunarContentPages\Models\Page;
use LunarContentPages\Rendering\PageRenderer;
use LunarContentPages\Support\MenuResolver;

Route::get('/api/content/pages/{path}', function (string $path) {
    $locale = request('locale', app()->getLocale());

    $page = Page::query()
        ->where('status', 'published')
        ->where("paths->{$locale}", trim($path, '/'))
        ->firstOrFail();

    return (new PageRenderer)->render($page, $locale);
})->where('path', '.*');

Route::get('/api/content/menus/{handle}', fn (string $handle) =>
    app(MenuResolver::class)->resolve($handle, request('locale', app()->getLocale()))
);
```

That is the entire contract — the response shapes are exactly what
[rendering a page](#rendering-a-page) and [menus](#menus) above define. What
the package deliberately leaves to you, because headless frontends differ on
all of it: authentication and rate limiting of the endpoints, caching (there
is none built in — the queries are cheap, but cache headers or a response
cache are application policy), draft previews, and alias-to-canonical
redirects.

## What there is not

No write API, no webhook or event surface for content changes, no draft/preview
mode, no versioning. Publishing state is binary (`draft` / `published` with a
`published_at` timestamp). If your frontend needs any of these, that is an
application-level feature built on the same models — not something the package
hides from you.
