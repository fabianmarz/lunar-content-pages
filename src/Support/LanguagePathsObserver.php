<?php

namespace LunarContentPages\Support;

use Illuminate\Support\Facades\Schema;
use Lunar\Core\Models\Language;
use LunarContentPages\Models\Page;

/**
 * Keeps `pages.paths` (one key per Lunar language) current when a language is created, re-coded,
 * made or unmade the default, or deleted. Runs inline (no queue) and is idempotent.
 *
 * It returns early while `pages.paths` does not exist: the app migration that makes German the
 * default saves Language models and sorts before the content pages migration that adds the column, so on an
 * existing install both run in one `migrate` and an unguarded rebuild would break the first.
 *
 * Bulk writes that bypass model events (`Language::query()->update()`, `withoutEvents`) are not seen:
 * `content-pages:rebuild-paths` remains the manual fallback.
 */
final class LanguagePathsObserver
{
    public function saved(Language $language): void
    {
        if ($language->wasRecentlyCreated || $language->wasChanged(['code', 'default'])) {
            $this->rebuild();
        }
    }

    public function deleted(Language $language): void
    {
        $this->rebuild();
    }

    private function rebuild(): void
    {
        if (! Schema::hasColumn('pages', 'paths')) {
            return;
        }

        Languages::forget();
        Page::rebuildPaths();
    }
}
