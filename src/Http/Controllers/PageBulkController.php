<?php

namespace LunarContentPages\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use LunarContentPages\Exceptions\PageHasChildren;
use LunarContentPages\Http\Requests\PageBulkRequest;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;
use LunarContentPages\Support\Languages;
use Throwable;

/**
 * Bulk publish, unpublish and delete. A batch never aborts: pages that cannot
 * be processed are skipped and named in the result message.
 */
class PageBulkController
{
    private const int LISTED_SKIPS = 5;

    public function publish(PageBulkRequest $request): RedirectResponse
    {
        return $this->changeStatus(
            $request,
            PageStatus::Published,
            fn (Page $page) => $page->publish(),
            'content-pages::pages.flash_bulk_published',
        );
    }

    public function unpublish(PageBulkRequest $request): RedirectResponse
    {
        return $this->changeStatus(
            $request,
            PageStatus::Draft,
            fn (Page $page) => $page->unpublish(),
            'content-pages::pages.flash_bulk_unpublished',
        );
    }

    public function destroy(PageBulkRequest $request): RedirectResponse
    {
        $processed = 0;
        $skipped = [];

        // Deepest first, so selecting a parent together with its children deletes both.
        $pages = $this->pages($request)
            ->sortByDesc(fn (Page $page): int => $page->depth())
            ->values();

        foreach ($pages as $page) {
            try {
                if ($page->pagesReferencingOwnMedia()->isNotEmpty()) {
                    $skipped[] = $this->skip($page, __('content-pages::pages.skip_reason_media_in_use'));

                    continue;
                }

                $page->delete();
                $processed++;
            } catch (PageHasChildren) {
                $skipped[] = $this->skip($page, __('content-pages::pages.skip_reason_has_children'));
            } catch (Throwable $e) {
                report($e);
                $skipped[] = $this->skip($page, __('content-pages::pages.skip_reason_error'));
            }
        }

        return $this->respond($processed, $skipped, 'content-pages::pages.flash_bulk_deleted');
    }

    /**
     * @param  Closure(Page): void  $change
     */
    private function changeStatus(PageBulkRequest $request, PageStatus $target, Closure $change, string $messageKey): RedirectResponse
    {
        $processed = 0;
        $skipped = [];

        foreach ($this->pages($request) as $page) {
            if ($page->status === $target) {
                continue;
            }

            try {
                $change($page);
                $processed++;
            } catch (Throwable $e) {
                report($e);
                $skipped[] = $this->skip($page, __('content-pages::pages.skip_reason_error'));
            }
        }

        return $this->respond($processed, $skipped, $messageKey);
    }

    /**
     * @return Collection<int, Page>
     */
    private function pages(PageBulkRequest $request): Collection
    {
        return Page::query()->whereIn('id', $request->validated('ids'))->get();
    }

    /**
     * @return array{page: string, reason: string}
     */
    private function skip(Page $page, string $reason): array
    {
        return [
            'page' => $page->translate('title', Languages::defaultCode()) ?: '#'.$page->id,
            'reason' => $reason,
        ];
    }

    /**
     * @param  array<int, array{page: string, reason: string}>  $skipped
     */
    private function respond(int $processed, array $skipped, string $messageKey): RedirectResponse
    {
        $skipMessage = $skipped === [] ? null : $this->skipMessage($skipped);

        if ($processed === 0) {
            return $skipMessage === null
                ? back()->with('success', __('content-pages::pages.flash_bulk_nothing_changed'))
                : back()->with('error', $skipMessage);
        }

        $message = trans_choice($messageKey, $processed, ['count' => $processed]);

        return back()->with('success', $skipMessage === null ? $message : $message.' '.$skipMessage);
    }

    /**
     * @param  array<int, array{page: string, reason: string}>  $skipped
     */
    private function skipMessage(array $skipped): string
    {
        $listed = array_map(
            fn (array $skip): string => $skip['page'].' ('.$skip['reason'].')',
            array_slice($skipped, 0, self::LISTED_SKIPS),
        );

        $list = implode(', ', $listed);
        $more = count($skipped) - count($listed);

        if ($more > 0) {
            $list = __('content-pages::pages.flash_bulk_skipped_more', ['list' => $list, 'count' => $more]);
        }

        return __('content-pages::pages.flash_bulk_skipped', ['list' => $list]);
    }
}
