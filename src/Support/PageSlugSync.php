<?php

namespace LunarContentPages\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Lunar\Core\Contracts\Actions\Urls\CreatesUrl;
use Lunar\Core\Contracts\Actions\Urls\DeletesUrl;
use Lunar\Core\Contracts\Actions\Urls\UpdatesUrl;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Url;
use LunarContentPages\Models\Page;

/**
 * Keeps a page's Lunar `urls` rows (the source of truth, edited through Lunar's own URL actions)
 * and the `slug` map on the page (a per-language cache that `paths`, the tree and the storefront
 * lookups read) in step. Either side can change first: the editor works on url rows, while
 * importers and the create form assign `slug` directly.
 */
class PageSlugSync
{
    private static bool $syncing = false;

    /**
     * Per language the slug a page is served under: the default url row when it is in that
     * language, otherwise the oldest one.
     *
     * @return array<string, string>
     */
    public static function slugsFor(Page $page): array
    {
        return self::rowsByLanguage($page)
            ->map(fn (Collection $rows): string => $rows->first()->slug)
            ->all();
    }

    /**
     * Url rows changed: refresh the page's `slug` cache (which in turn refreshes its `paths`).
     */
    public static function pull(Page $page): void
    {
        if (self::$syncing) {
            return;
        }

        $slugs = self::slugsFor($page);
        $current = array_filter((array) $page->slug, 'filled');

        ksort($slugs);
        ksort($current);

        if ($slugs === $current) {
            return;
        }

        self::guarded(fn () => $page->forceFill(['slug' => $slugs])->save());
    }

    /**
     * The `slug` map was assigned directly: make the url rows match it, through Lunar's actions so
     * the default flag keeps its rules. Languages missing from the map lose their rows.
     */
    public static function push(Page $page): void
    {
        if (self::$syncing) {
            return;
        }

        self::guarded(function () use ($page): void {
            $slugs = array_filter((array) $page->slug, 'filled');
            $languageIds = Language::query()->pluck('id', 'code');
            $rows = self::rowsByLanguage($page);

            foreach ($slugs as $code => $slug) {
                $languageId = $languageIds[$code] ?? null;

                if ($languageId === null) {
                    continue;
                }

                $primary = $rows->get($code)?->first();

                if ($primary === null) {
                    app(CreatesUrl::class)->execute($page, ['language_id' => $languageId, 'slug' => $slug]);
                } elseif ($primary->slug !== $slug) {
                    app(UpdatesUrl::class)->execute($primary, ['language_id' => $languageId, 'slug' => $slug]);
                }
            }

            foreach ($rows as $code => $group) {
                if (! array_key_exists($code, $slugs)) {
                    $group->each(fn (Url $url) => app(DeletesUrl::class)->execute($url));
                }
            }
        });
    }

    /**
     * Makes sure every language with a title has a slug: rows are first built from the `slug`
     * cache (pages that predate the url rows), then any language still without one gets a slug
     * derived from its title, made unique among the page's siblings. Editors only adjust slugs.
     */
    public static function ensure(Page $page): void
    {
        if (self::$syncing) {
            return;
        }

        if (! $page->urls()->exists() && filled($page->slug)) {
            self::push($page);
        }

        self::guarded(function () use ($page): void {
            $languageIds = Language::query()->pluck('id', 'code');
            $existing = self::rowsByLanguage($page);

            foreach (array_filter((array) $page->title, 'filled') as $code => $title) {
                if ($existing->has($code) || ! isset($languageIds[$code])) {
                    continue;
                }

                $slug = self::uniqueSlug($page, $code, Str::slug((string) $title));

                if ($slug !== null) {
                    app(CreatesUrl::class)->execute($page, ['language_id' => $languageIds[$code], 'slug' => $slug]);
                }
            }
        });

        self::pull($page);
    }

    /**
     * The base slug, or the first `base-2`, `base-3`, … that is free under the page's parent.
     */
    private static function uniqueSlug(Page $page, string $code, string $base): ?string
    {
        if ($base === '') {
            return null;
        }

        $suffix = 0;

        do {
            $suffix++;
            $candidate = $suffix === 1 ? $base : "{$base}-{$suffix}";
        } while (PagePlacement::slugError($page, $page->parent_id, $code, $candidate) !== null);

        return $candidate;
    }

    /**
     * @return Collection<string, Collection<int, Url>>
     */
    private static function rowsByLanguage(Page $page): Collection
    {
        return $page->urls()
            ->with('language:id,code')
            ->orderByDesc('default')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Url $url): string => $url->language->code);
    }

    private static function guarded(callable $work): void
    {
        self::$syncing = true;

        try {
            $work();
        } finally {
            self::$syncing = false;
        }
    }
}
