<?php

namespace LunarContentPages\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LunarContentPages\Contracts\StorefrontUrlResolver;
use LunarContentPages\Models\Menu;
use LunarContentPages\Models\NavigationItem;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;

/**
 * Resolves a menu handle to a nested tree of storefront-ready entries in a constant number of
 * queries. Targets that are missing, unpublished or unlinkable are skipped together with their
 * children; URLs come from the host's StorefrontUrlResolver.
 */
final class MenuResolver
{
    private const int GUARD_DEPTH = 10;

    /**
     * @return array<int, array{label: string, url: string, new_tab: bool, children: array<int, mixed>}>
     */
    public function resolve(string $handle, ?string $locale = null): array
    {
        $codes = Languages::codes();
        $default = Languages::defaultCode();
        $locale ??= app()->getLocale();
        $locale = in_array($locale, $codes, true) ? $locale : $default;

        $menu = Menu::query()->where('handle', $handle)->first();

        if ($menu === null) {
            return [];
        }

        $byParent = NavigationItem::query()
            ->where('menu_id', $menu->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (NavigationItem $item): int => $item->parent_id ?? 0);

        $items = $byParent->flatten(1);
        $targets = $this->loadTargets($items);
        $resolver = app()->bound(StorefrontUrlResolver::class) ? app(StorefrontUrlResolver::class) : null;

        $build = function (int $parentId, int $depth) use (&$build, $byParent, $targets, $resolver, $locale, $default): array {
            if ($depth > self::GUARD_DEPTH) {
                return [];
            }

            $tree = [];

            foreach ($byParent->get($parentId, collect()) as $item) {
                $target = $item->linkable_id === null ? null : ($targets[$item->linkable_type][$item->linkable_id] ?? null);
                $url = $this->urlFor($item, $target, $resolver, $locale, $default);

                if ($url === null) {
                    continue;
                }

                $tree[] = [
                    'label' => $this->label($item, $target, $locale, $default),
                    'url' => $url,
                    'new_tab' => (bool) $item->new_tab,
                    'children' => $build($item->id, $depth + 1),
                ];
            }

            return $tree;
        };

        return $build(0, 0);
    }

    /**
     * One batched query per target kind that is present.
     *
     * @param  Collection<int, NavigationItem>  $items
     * @return array<string, Collection<int, Model>>
     */
    private function loadTargets(Collection $items): array
    {
        $targets = [];

        foreach (NavigationItem::TARGETS as $alias => $class) {
            $ids = $items
                ->filter(fn (NavigationItem $item): bool => $item->linkable_type === $alias && $item->linkable_id !== null)
                ->pluck('linkable_id')
                ->unique()
                ->all();

            if ($ids === []) {
                continue;
            }

            $query = $class::query()->whereIn('id', $ids);

            $targets[$alias] = $alias === 'page'
                ? $query->select(['id', 'title', 'slug', 'paths', 'status'])->get()->keyBy('id')
                : $query->with('urls')->get()->keyBy('id');
        }

        return $targets;
    }

    private function urlFor(NavigationItem $item, ?Model $target, ?StorefrontUrlResolver $resolver, string $locale, string $default): ?string
    {
        if ($item->type === 'link') {
            $urls = (array) $item->url;
            $url = $this->filled($urls[$locale] ?? null) ?? $this->filled($urls[$default] ?? null);

            return $url !== null && MenuUrl::isSafe($url) ? $url : null;
        }

        if ($resolver === null || $target === null || $item->type !== $item->linkable_type) {
            return null;
        }

        if ($target instanceof Page) {
            if ($target->status !== PageStatus::Published) {
                return null;
            }

            $paths = (array) $target->paths;
            $path = $paths[$locale] ?? $paths[$default] ?? $target->path($default);

            return $resolver->url((string) $path, $locale);
        }

        return $resolver->modelUrl($target, $locale);
    }

    private function label(NavigationItem $item, ?Model $target, string $locale, string $default): string
    {
        $labels = (array) $item->label;
        $titles = $this->titles($target);

        return $this->filled($labels[$locale] ?? null)
            ?? $this->filled($titles[$locale] ?? null)
            ?? $this->filled($labels[$default] ?? null)
            ?? $this->filled($titles[$default] ?? null)
            ?? '';
    }

    /**
     * Raw per-language titles of a target, never through translate().
     *
     * @return array<string, mixed>
     */
    private function titles(?Model $target): array
    {
        if ($target === null) {
            return [];
        }

        $raw = $target instanceof Page ? $target->title : $target->name;

        return $raw instanceof Collection ? $raw->all() : (array) $raw;
    }

    private function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
