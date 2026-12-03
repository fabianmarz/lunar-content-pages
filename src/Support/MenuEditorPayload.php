<?php

namespace LunarContentPages\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LunarContentPages\Models\Menu;
use LunarContentPages\Models\NavigationItem;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;

/**
 * Builds the nested item list and the page list the menu editor needs, from one items query
 * plus at most one batched query per target kind. Titles are the raw per-language maps.
 */
final class MenuEditorPayload
{
    private const int GUARD_DEPTH = 10;

    private const string PUBLISHED = 'published';

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function for(Menu $menu): array
    {
        $byParent = NavigationItem::query()
            ->where('menu_id', $menu->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (NavigationItem $item): int => $item->parent_id ?? 0);

        $targets = self::loadTargets($byParent->flatten(1));

        $build = function (int $parentId, int $depth) use (&$build, $byParent, $targets): array {
            if ($depth > self::GUARD_DEPTH) {
                return [];
            }

            return $byParent->get($parentId, collect())
                ->map(fn (NavigationItem $item): array => [
                    'key' => (string) $item->id,
                    'type' => $item->type,
                    'linkable_id' => $item->linkable_id,
                    'label' => self::map($item->label),
                    'url' => self::map($item->url),
                    'new_tab' => (bool) $item->new_tab,
                    'target' => self::target($item, $targets),
                    'children' => $build($item->id, $depth + 1),
                ])
                ->all();
        };

        return $build(0, 0);
    }

    /**
     * Every page in tree order, for the page picker. Depth comes from `parent_id` adjacency in
     * memory, so stale `_lft/_rgt` values cannot break it.
     *
     * @return list<array{id: int, depth: int, title: array<string, mixed>|object, paths: array<string, mixed>|object, status: string}>
     */
    public static function pages(): array
    {
        $pages = Page::query()
            ->select(['id', 'parent_id', 'title', 'paths', 'status', '_lft'])
            ->orderBy('_lft')
            ->orderBy('id')
            ->get();
        $known = $pages->keyBy('id');
        $children = $pages->groupBy(fn (Page $page) => $known->has($page->parent_id) ? $page->parent_id : 0);
        $rows = [];

        $walk = function (int $parentKey, int $depth) use (&$walk, &$rows, $children): void {
            foreach ($children->get($parentKey, []) as $page) {
                $rows[] = [
                    'id' => $page->id,
                    'depth' => $depth,
                    'title' => self::map($page->title),
                    'paths' => self::map($page->paths),
                    'status' => $page->status->value,
                ];

                if ($depth < self::GUARD_DEPTH) {
                    $walk($page->id, $depth + 1);
                }
            }
        };

        $walk(0, 0);

        return $rows;
    }

    /**
     * @param  Collection<int, NavigationItem>  $items
     * @return array<string, Collection<int, Model>>
     */
    private static function loadTargets(Collection $items): array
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
                ? $query->select(['id', 'title', 'status'])->get()->keyBy('id')
                : $query->get()->keyBy('id');
        }

        return $targets;
    }

    /**
     * @param  array<string, Collection<int, Model>>  $targets
     * @return array{title: array<string, mixed>|object|null, state: string, hint: string|null}|null
     */
    private static function target(NavigationItem $item, array $targets): ?array
    {
        if ($item->type === 'link' || $item->linkable_id === null) {
            return null;
        }

        $model = $targets[$item->linkable_type][$item->linkable_id] ?? null;

        if ($model === null) {
            return [
                'title' => null,
                'state' => 'missing',
                'hint' => null,
            ];
        }

        if ($model instanceof Page) {
            return [
                'title' => self::map($model->title),
                'state' => $model->status === PageStatus::Published ? 'ok' : 'unpublished',
                'hint' => $model->status->value,
            ];
        }

        $status = (string) $model->getAttribute('status');

        return [
            'title' => self::map($model->name),
            'state' => $status === self::PUBLISHED ? 'ok' : 'unpublished',
            'hint' => $status,
        ];
    }

    /**
     * Raw map as an array, or an empty object so JSON keeps an object.
     *
     * @return array<string, mixed>|object
     */
    private static function map(mixed $value): array|object
    {
        $array = $value instanceof Collection ? $value->all() : (array) $value;

        return $array === [] ? (object) [] : $array;
    }
}
