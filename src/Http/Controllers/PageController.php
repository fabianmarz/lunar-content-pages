<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;
use Lunar\Core\Models\Url;
use Lunar\Panel\Facades\Panel;
use Lunar\Panel\Tables\Support\ColumnType;
use LunarContentPages\Blocks\BlockRegistry;
use LunarContentPages\Exceptions\PageHasChildren;
use LunarContentPages\Http\Requests\PageMoveRequest;
use LunarContentPages\Http\Requests\PageRequest;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;
use LunarContentPages\Support\Languages;
use LunarContentPages\Support\PageSlugSync;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PageController
{
    /** @var list<string> */
    private const array SORTABLE = ['title', 'status', 'published_at', 'created_at'];

    public function index(Request $request): Response
    {
        $sort = in_array($request->string('sort')->value(), self::SORTABLE, true)
            ? $request->string('sort')->value()
            : 'created_at';

        $direction = $request->string('direction')->value() === 'asc' ? 'asc' : 'desc';

        $status = in_array($request->string('status')->value(), ['draft', 'published'], true)
            ? $request->string('status')->value()
            : null;

        $view = $request->string('view')->value() === 'tree' ? 'tree' : 'list';
        $treeActive = $view === 'tree'
            && ! $request->filled('q')
            && ! in_array($request->string('sort')->value(), self::SORTABLE, true);
        $resolver = Panel::resolveExtensions('content.pages.index');
        $default = Languages::defaultCode();
        $codes = Languages::codes();

        if ($treeActive) {
            $rows = $this->treeRows($status, $resolver, $codes);
            $pages = [
                'data' => $rows,
                'current_page' => 1,
                'last_page' => 1,
                'prev_page_url' => null,
                'next_page_url' => null,
                'from' => $rows === [] ? null : 1,
                'to' => $rows === [] ? null : count($rows),
                'total' => count(array_filter($rows, fn (array $row): bool => $row['filter_match'])),
            ];
        } else {
            $pages = Page::query()
                ->withAncestors()
                ->when($request->filled('q'), function ($query) use ($request, $codes) {
                    $like = '%'.$request->string('q')->value().'%';

                    $query->where(function ($q) use ($like, $codes) {
                        foreach ($codes as $code) {
                            $q->orWhere("title->{$code}", 'like', $like)->orWhere("slug->{$code}", 'like', $like);
                        }
                    });
                })
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->orderBy($sort === 'title' ? 'title->'.$default : $sort, $direction)
                ->paginate(25)
                ->withQueryString();

            $pages->setCollection($pages->getCollection()->map(fn (Page $page): array => [
                ...$this->baseRow($page, $resolver, $codes),
                'parent_id' => $page->parent_id,
                'depth' => 0,
                'filter_match' => true,
            ]));
        }

        $firstPartyColumns = [
            [
                'key' => 'title',
                'label' => __('content-pages::pages.column_title'),
                'width' => 'minmax(0,1.6fr)',
            ],
            [
                'key' => 'slug',
                'label' => __('content-pages::pages.column_slug'),
                'width' => 'minmax(0,1.2fr)',
            ],
            [
                'key' => 'status',
                'label' => __('content-pages::pages.column_status'),
                'width' => '110px',
            ],
            [
                'key' => 'published_at',
                'label' => __('content-pages::pages.column_published'),
                'width' => '170px',
                'type' => ColumnType::date('medium')->toArray(),
            ],
        ];

        $counts = Page::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $published = (int) ($counts[PageStatus::Published->value] ?? 0);
        $draft = (int) ($counts[PageStatus::Draft->value] ?? 0);

        return Inertia::render('content-pages::Pages/Index', [
            'pages' => $pages,
            'tableActions' => $resolver->getActions(),
            'tableBulkActions' => $resolver->getBulkActions(),
            'columns' => $resolver->mergeAndOrderColumns($firstPartyColumns),
            'totalCount' => Page::count(),
            'kpis' => [
                'total' => $published + $draft,
                'published' => $published,
                'draft' => $draft,
            ],
            'view' => $view,
            'treeActive' => $treeActive,
            'maxDepth' => Page::MAX_DEPTH,
            'filters' => $request->only(['q', 'status', 'sort', 'direction']),
            'urls' => [
                'index' => route('panel.content.pages.index'),
                'create' => route('panel.content.pages.create'),
            ],
        ]);
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, mixed>
     */
    private function baseRow(Page $page, mixed $resolver, array $codes): array
    {
        $default = Languages::defaultCode();

        return [
            'id' => $page->id,
            'title' => $page->translate('title', $default),
            'title_missing' => (($page->title ?? [])[$default] ?? '') === '',
            'missing_languages' => $page->missingLanguages($codes),
            'slug' => '/'.($page->paths[$default] ?? $page->path($default)),
            'status' => $page->status->value,
            'status_label' => $page->status->label(),
            'status_tone' => $page->status->tone(),
            'published_at' => $page->published_at?->toIso8601String(),
            'edit_url' => route('panel.content.pages.edit', $page),
            '_actions' => $resolver->resolveRowActionUrls($page),
        ];
    }

    /**
     * Every page in pre-order (siblings by `_lft`, then id) for the tree view. Depth, child
     * flags and ancestor sets come from `parent_id` adjacency in memory, so the query count
     * is constant and stale `_lft/_rgt` cannot break the hierarchy. With a status filter,
     * non-matching ancestors of a match stay (`filter_match` false) so no match is orphaned.
     *
     * @param  list<string>  $codes
     * @return list<array<string, mixed>>
     */
    private function treeRows(?string $status, mixed $resolver, array $codes): array
    {
        $pages = Page::query()
            ->select(['id', 'parent_id', 'title', 'slug', 'paths', 'status', 'published_at', '_lft'])
            ->orderBy('_lft')
            ->orderBy('id')
            ->get();
        $known = $pages->keyBy('id');
        $children = $pages->groupBy(fn (Page $page) => $known->has($page->parent_id) ? $page->parent_id : 0);

        foreach ($pages as $page) {
            $page->setRelation('parent', $known->get($page->parent_id));
        }

        $heights = [];
        $height = function (int $id) use (&$height, &$heights, $children): int {
            if (isset($heights[$id])) {
                return $heights[$id];
            }

            $heights[$id] = 0;

            foreach ($children->get($id, []) as $child) {
                $heights[$id] = max($heights[$id], 1 + $height($child->id));
            }

            return $heights[$id];
        };

        $keep = null;

        if ($status !== null) {
            $keep = [];

            foreach ($pages->where('status', PageStatus::from($status)) as $match) {
                $cursor = $match;

                for ($guard = 0; $cursor !== null && $guard < 20; $guard++) {
                    $keep[$cursor->id] = true;
                    $cursor = $known->get($cursor->parent_id);
                }
            }
        }

        $rows = [];
        $visited = [];
        $walk = function (int $parentKey, int $depth) use (&$walk, &$rows, &$visited, $children, $keep, $status, $resolver, $height, $codes): void {
            foreach ($children->get($parentKey, []) as $page) {
                if (isset($visited[$page->id]) || ($keep !== null && ! isset($keep[$page->id]))) {
                    continue;
                }

                $visited[$page->id] = true;
                $index = count($rows);
                $rows[] = [
                    ...$this->baseRow($page, $resolver, $codes),
                    'parent_id' => $page->parent_id,
                    'depth' => $depth,
                    'has_children' => false,
                    'subtree_height' => $height($page->id),
                    'filter_match' => $status === null || $page->status->value === $status,
                    'move_url' => route('panel.content.pages.move', $page),
                ];

                $before = count($rows);
                $walk($page->id, $depth + 1);
                $rows[$index]['has_children'] = count($rows) > $before;
            }
        };

        $walk(0, 0);

        return $rows;
    }

    public function create(Request $request): Response
    {
        $parentId = $request->integer('parent');

        return Inertia::render('content-pages::Pages/Form', [
            'page' => null,
            'parentOptions' => $this->parentOptions(),
            'initialParentId' => $parentId > 0 && Page::query()->whereKey($parentId)->exists() ? $parentId : null,
            'media' => [],
            'blockTypes' => BlockRegistry::schema(),
            'languages' => Languages::all(),
            'urls' => [
                'store' => route('panel.content.pages.store'),
                'index' => route('panel.content.pages.index'),
                'mediaPicker' => Route::has('panel.media.picker') ? route('panel.media.picker') : null,
                'mediaLibraryUpload' => Route::has('panel.media.store') ? route('panel.media.store') : null,
            ],
        ]);
    }

    public function store(PageRequest $request): RedirectResponse
    {
        $page = Page::create($request->validated());

        $this->stampPublishDate($page);

        return redirect()
            ->route('panel.content.pages.edit', $page)
            ->with('success', __('content-pages::pages.flash_created'));
    }

    public function edit(Page $page): Response
    {
        // Pages that predate the url rows, or gained a translation without a slug, get theirs here.
        PageSlugSync::ensure($page);
        $page->refresh();

        return Inertia::render('content-pages::Pages/Form', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title ?? (object) [],
                'slug' => $page->slug ?? (object) [],
                'parent_id' => $page->parent_id,
                'paths' => $page->paths ?: (object) [],
                'child_count' => $page->children()->count(),
                'status' => $page->status->value,
                'published_at' => $page->published_at?->format('Y-m-d\TH:i'),
                'blocks' => $page->blocks ?: (object) [],
            ],
            'pageUrls' => $this->pageUrls($page),
            'parentOptions' => $this->parentOptions($page),
            'blockTypes' => BlockRegistry::schema(),
            'languages' => Languages::all(),
            // Preview URLs for the page's own images plus any library file its
            // image blocks reference — the editor only needs ids and display URLs.
            'media' => $this->blockMedia($page),
            'urls' => [
                'update' => route('panel.content.pages.update', $page),
                'destroy' => route('panel.content.pages.destroy', $page),
                'urlsStore' => route('panel.content.pages.urls.store', $page),
                'index' => route('panel.content.pages.index'),
                'media' => route('panel.content.pages.media.store', $page),
                'mediaPicker' => Route::has('panel.media.picker') ? route('panel.media.picker') : null,
                'mediaLibraryUpload' => Route::has('panel.media.store') ? route('panel.media.store') : null,
            ],
        ]);
    }

    /**
     * The page's Lunar url rows in the shape of the product edit page, default first.
     *
     * @return Collection<int, array{id: int, slug: string, default: bool, language_id: int, language_code: string, preview_url: ?string, update_url: string, destroy_url: string}>
     */
    private function pageUrls(Page $page): Collection
    {
        return $page->urls()
            ->with('language:id,code,name')
            ->orderByDesc('default')
            ->orderBy('id')
            ->get()
            ->map(fn (Url $url): array => [
                'id' => $url->id,
                'slug' => $url->slug,
                'default' => $url->default,
                'language_id' => $url->language_id,
                'language_code' => $url->language->code,
                'preview_url' => $page->url($url->language->code),
                'update_url' => route('panel.content.pages.urls.update', [$page, $url]),
                'destroy_url' => route('panel.content.pages.urls.destroy', [$page, $url]),
            ]);
    }

    /**
     * Every page in tree order (siblings by `_lft`, then id) for the parent select.
     * Walks `parent_id` adjacency in memory, so it needs one query and stays correct
     * even when `_lft/_rgt` are stale. Self and descendants of the edited page, and
     * pages that would push the edited subtree past Page::MAX_DEPTH, are disabled.
     *
     * @return list<array{id: int, depth: int, label: string, paths: array<string, string>|object, disabled: bool}>
     */
    private function parentOptions(?Page $edited = null): array
    {
        // Only the columns the select needs: block payloads of every page would be loaded otherwise.
        $pages = Page::query()
            ->select(['id', 'parent_id', 'title', 'paths', '_lft'])
            ->orderBy('_lft')
            ->orderBy('id')
            ->get();
        $known = $pages->keyBy('id');
        $children = $pages->groupBy(fn (Page $page) => $known->has($page->parent_id) ? $page->parent_id : 0);
        $default = Languages::defaultCode();
        $editedHeight = $edited?->subtreeHeight() ?? 0;
        $options = [];

        $walk = function (int $parentKey, int $depth, bool $inEditedSubtree) use (&$walk, &$options, $children, $edited, $editedHeight, $default): void {
            foreach ($children->get($parentKey, []) as $page) {
                $inSubtree = $inEditedSubtree || $page->getKey() === $edited?->getKey();

                $options[] = [
                    'id' => $page->id,
                    'depth' => $depth,
                    'label' => ($page->title[$default] ?? '') ?: '#'.$page->id,
                    'paths' => $page->paths ?: (object) [],
                    'disabled' => $inSubtree || $depth + 1 + $editedHeight + 1 > Page::MAX_DEPTH,
                ];

                if ($depth < 20) {
                    $walk($page->id, $depth + 1, $inSubtree);
                }
            }
        };

        $walk(0, 0, false);

        return $options;
    }

    /**
     * @return Collection<int, array{id: int, url: ?string, original_url: string, name: string}>
     */
    private function blockMedia(Page $page): Collection
    {
        $referenced = collect($page->referencedMediaIds());

        $own = $page->getMedia(config('lunar.media.collection'))->pluck('id');

        return Media::query()
            ->whereIn('id', $own->merge($referenced)->unique()->all())
            ->get()
            ->mapWithKeys(fn (Media $media) => [$media->id => [
                'id' => $media->id,
                'url' => $media->getAvailableUrl(['small']),
                'original_url' => $media->getUrl(),
                'name' => $media->file_name,
            ]]);
    }

    public function update(PageRequest $request, Page $page): RedirectResponse
    {
        $page->update($request->validated());

        $this->stampPublishDate($page->refresh());

        return back()->with('success', __('content-pages::pages.flash_updated'));
    }

    public function move(PageMoveRequest $request, Page $page): RedirectResponse
    {
        $previousParentId = $page->parent_id;

        try {
            $page->moveTo($request->parentId(), $request->beforePage(), $request->afterPage());
        } catch (LogicException) {
            return back()->with('error', __('content-pages::pages.move_invalid'));
        }

        $urlsChanged = $page->parent_id !== $previousParentId && $page->subtreeHasPublished();

        return back()->with('success', __($urlsChanged ? 'content-pages::pages.flash_moved_urls_changed' : 'content-pages::pages.flash_moved'));
    }

    public function destroy(Page $page): RedirectResponse
    {
        try {
            $page->assertNoChildren();
        } catch (PageHasChildren $e) {
            return back()->with('error', $e->getMessage());
        }

        $referencing = $page->pagesReferencingOwnMedia();

        if ($referencing->isNotEmpty()) {
            return back()->with('error', __('content-pages::pages.flash_delete_blocked', [
                'titles' => $referencing->map(fn (Page $other) => $other->translate('title', Languages::defaultCode()))->implode(', '),
            ]));
        }

        try {
            $page->delete();
        } catch (PageHasChildren $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('panel.content.pages.index')
            ->with('success', __('content-pages::pages.flash_deleted'));
    }

    /**
     * Send the browser to the page's storefront URL. `Inertia::location()` makes Inertia
     * visits do a full navigation instead of showing the storefront HTML in its error modal.
     */
    public function view(Page $page): SymfonyResponse
    {
        $url = $page->url();

        abort_if($url === null, 404);

        return Inertia::location($url);
    }

    public function publish(Page $page): RedirectResponse
    {
        $page->publish();

        return back()->with('success', __('content-pages::pages.flash_published'));
    }

    public function unpublish(Page $page): RedirectResponse
    {
        $page->unpublish();

        return back()->with('success', __('content-pages::pages.flash_unpublished'));
    }

    /**
     * A page saved with status "published" gets its publish date stamped once;
     * an explicit date entered in the form is left alone.
     */
    private function stampPublishDate(Page $page): void
    {
        if ($page->status === PageStatus::Published && $page->published_at === null) {
            $page->update(['published_at' => now()]);
        }
    }
}
