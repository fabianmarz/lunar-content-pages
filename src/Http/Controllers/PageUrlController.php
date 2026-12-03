<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Lunar\Core\Contracts\Actions\Urls\CreatesUrl;
use Lunar\Core\Contracts\Actions\Urls\DeletesUrl;
use Lunar\Core\Contracts\Actions\Urls\UpdatesUrl;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Url;
use LunarContentPages\Http\Requests\PageUrlRequest;
use LunarContentPages\Models\Page;
use LunarContentPages\Support\Languages;

/**
 * A page's URL slugs: Lunar's url rows, written through Lunar's own actions exactly like the
 * product edit page does. The page's `slug` cache and `paths` follow through the url events.
 */
class PageUrlController
{
    public function store(PageUrlRequest $request, Page $page, CreatesUrl $createsUrl): RedirectResponse
    {
        $createsUrl->execute($page, $request->validated());

        return back()->with('success', __('panel::urls.flash_created'));
    }

    public function update(PageUrlRequest $request, Page $page, Url $url, UpdatesUrl $updatesUrl): RedirectResponse
    {
        $this->assertBelongsTo($page, $url);

        $updatesUrl->execute($url, $request->validated());

        return back()->with('success', __('panel::urls.flash_updated'));
    }

    public function destroy(Page $page, Url $url, DeletesUrl $deletesUrl): RedirectResponse
    {
        $this->assertBelongsTo($page, $url);

        $defaultLanguageId = Language::query()->where('code', Languages::defaultCode())->value('id');

        if ($url->language_id === $defaultLanguageId && $page->urls()->where('language_id', $defaultLanguageId)->count() === 1) {
            return back()->with('error', __('content-pages::pages.slug_default_language_required'));
        }

        $deletesUrl->execute($url);

        return back()->with('success', __('panel::urls.flash_deleted'));
    }

    private function assertBelongsTo(Page $page, Url $url): void
    {
        abort_unless(
            $url->element_type === $page->getMorphClass() && (int) $url->element_id === $page->getKey(),
            404,
        );
    }
}
