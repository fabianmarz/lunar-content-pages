<?php

namespace LunarContentPages\Support;

use LunarContentPages\Models\Page;

/**
 * Shared hierarchy placement rules used by the editor form and tree moves.
 */
class PagePlacement
{
    public static function parentError(?Page $page, ?int $parentId): ?string
    {
        if ($parentId === null) {
            return null;
        }

        if ($page !== null) {
            if ($parentId === $page->getKey()) {
                return __('content-pages::pages.parent_id_self');
            }

            if (self::isDescendantOf($parentId, $page)) {
                return __('content-pages::pages.parent_id_descendant');
            }
        }

        $parent = Page::query()->find($parentId);
        $subtreeHeight = $page?->subtreeHeight() ?? 0;

        if ($parent !== null && $parent->depth() + 1 + $subtreeHeight + 1 > Page::MAX_DEPTH) {
            return __('content-pages::pages.parent_id_too_deep', ['max' => Page::MAX_DEPTH]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $slugs
     * @return array<string, string> validation errors keyed by slug.{language}
     */
    public static function slugErrors(?Page $page, ?int $parentId, array $slugs): array
    {
        $errors = [];

        foreach ($slugs as $code => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }

            if ($error = self::slugError($page, $parentId, (string) $code, $value)) {
                $errors["slug.{$code}"] = $error;
            }
        }

        return $errors;
    }

    public static function slugError(?Page $page, ?int $parentId, string $code, string $value): ?string
    {
        $homeId = Page::homeId();
        $topLevel = $parentId === null || $parentId === $homeId;

        if ($topLevel && in_array(strtolower($value), array_map('strtolower', Languages::codes()), true)) {
            return __('content-pages::pages.slug_reserved_language_code', ['slug' => $value]);
        }

        $parentIds = $topLevel ? [null, $homeId] : [$parentId];

        return self::slugIsTaken($page, $code, $value, $parentIds)
            ? __('content-pages::pages.slug_taken_under_parent')
            : null;
    }

    private static function isDescendantOf(int $candidateId, Page $page): bool
    {
        $cursor = $candidateId;

        for ($guard = 0; $cursor !== null && $guard < 20; $guard++) {
            if ($cursor === $page->getKey()) {
                return true;
            }

            $cursor = Page::query()->whereKey($cursor)->value('parent_id');
        }

        return false;
    }

    /**
     * @param  list<int|null>  $parentIds
     */
    private static function slugIsTaken(?Page $page, string $code, string $value, array $parentIds): bool
    {
        $ids = array_values(array_filter($parentIds, fn (?int $id): bool => $id !== null));

        $siblings = Page::query()
            ->where(function ($query) use ($parentIds, $ids): void {
                if (in_array(null, $parentIds, true)) {
                    $query->whereNull('parent_id')->orWhereIn('parent_id', $ids);
                } else {
                    $query->whereIn('parent_id', $ids);
                }
            })
            ->when($page, fn ($query, $page) => $query->whereKeyNot($page->getKey()));

        if ((clone $siblings)->where("slug->{$code}", $value)->exists()) {
            return true;
        }

        // Alias rows are not part of the slug cache, but they still claim the same public path.
        return $siblings
            ->whereHas('urls', fn ($query) => $query
                ->where('slug', $value)
                ->whereHas('language', fn ($language) => $language->where('code', $code)))
            ->exists();
    }
}
