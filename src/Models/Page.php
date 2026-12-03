<?php

namespace LunarContentPages\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lunar\Core\Models\Concerns\HasMedia;
use Lunar\Core\Models\Concerns\HasTranslations;
use Lunar\Core\Models\Concerns\HasUrls;
use Lunar\Nestedset\NodeTrait;
use LunarContentPages\Blocks\BlockRegistry;
use LunarContentPages\Contracts\StorefrontUrlResolver;
use LunarContentPages\Exceptions\PageHasChildren;
use LunarContentPages\Hero;
use LunarContentPages\PageStatus;
use LunarContentPages\Support\Languages;
use LunarContentPages\Support\PageSlugSync;
use Spatie\MediaLibrary\HasMedia as SpatieHasMedia;

/**
 * `title` and `slug` are `{language code: value}` maps; read them with
 * `translate('title')`, which falls back to the default language. `blocks` is
 * a `{language code: block list}` map, read with `blocksFor()`.
 */
class Page extends Model implements SpatieHasMedia
{
    use HasMedia;
    use HasTranslations;
    use HasUrls;
    use NodeTrait;

    /** Deepest allowed nesting: a top-level page is level 1. */
    public const int MAX_DEPTH = 4;

    private const int ANCESTOR_DEPTH = self::MAX_DEPTH;

    /** @var list<string> */
    protected $fillable = [
        'parent_id',
        'title',
        'slug',
        'status',
        'published_at',
        'blocks',
        'hero',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'published_at' => 'datetime',
            'title' => 'array',
            'slug' => 'array',
            'paths' => 'array',
            'blocks' => 'array',
            'hero' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Media rows/files don't cascade on their own. Cleared only once the row is
        // gone, so a failed delete leaves the images in place. The closure returns
        // nothing: a non-null return value would halt later listeners.
        static::deleted(function (Page $page): void {
            $page->clearMediaCollection(config('lunar.media.collection'));
        });

        // `paths` is a cache of path(): refresh it for the page and its subtree
        // whenever the inputs of path() (slug, parent) may have changed.
        static::saved(function (Page $page): void {
            if ($page->wasRecentlyCreated || $page->wasChanged(['slug', 'parent_id'])) {
                $page->refreshPaths();
            }

            // The `slug` map was assigned directly (create form, importers): mirror it into
            // the Lunar url rows, which are the source of truth the editor works on.
            if ($page->wasChanged('slug') || ($page->wasRecentlyCreated && filled($page->slug))) {
                PageSlugSync::push($page);
            }

            // A language that gained a title without a slug gets one derived from it.
            if ($page->wasRecentlyCreated || $page->wasChanged('title')) {
                PageSlugSync::ensure($page);
            }
        });
    }

    /**
     * Deleting the row and clearing its media happen in one transaction. A page
     * with children is never deleted: NodeTrait would mass-delete the subtree
     * without model events once the row is gone.
     *
     * @throws PageHasChildren
     */
    public function delete(): ?bool
    {
        $this->assertNoChildren();

        return DB::transaction(fn () => parent::delete());
    }

    /**
     * @throws PageHasChildren
     */
    public function assertNoChildren(): void
    {
        $count = static::query()->where('parent_id', $this->getKey())->count();

        if ($count > 0) {
            throw new PageHasChildren($count);
        }
    }

    /**
     * The root page whose default-language slug is "home": its children are served without a prefix.
     */
    public static function homeId(): ?int
    {
        return static::query()
            ->whereNull('parent_id')
            ->where('slug->'.Languages::defaultCode(), 'home')
            ->value('id');
    }

    /**
     * Adjacency based (not `_lft/_rgt`, which may be stale until fixTree()).
     */
    public function hasChildren(): bool
    {
        return static::query()->where('parent_id', $this->getKey())->exists();
    }

    /**
     * Number of ancestors: 0 for a top-level page.
     */
    public function depth(): int
    {
        $depth = 0;
        $parentId = $this->parent_id;

        while ($parentId !== null && $depth < 20) {
            $parentId = static::query()->whereKey($parentId)->value('parent_id');
            $depth++;
        }

        return $depth;
    }

    /**
     * Levels below this page: 0 for a leaf.
     */
    public function subtreeHeight(): int
    {
        $height = 0;
        $ids = [$this->getKey()];

        while ($height < 20) {
            $ids = static::query()->whereIn('parent_id', $ids)->pluck('id')->all();

            if ($ids === []) {
                break;
            }

            $height++;
        }

        return $height;
    }

    /**
     * Moves the page (with its subtree) in one transaction: before or after a
     * sibling, otherwise to the end of the parent's children (null = top level).
     * The `saved` hook refreshes `paths` of the page and its subtree when the
     * parent changed; a pure reorder changes no URL.
     */
    public function moveTo(?int $parentId, ?Page $before = null, ?Page $after = null): void
    {
        DB::transaction(function () use ($parentId, $before, $after): void {
            // The request was validated before this transaction: re-read the reference and
            // refuse to move against a stale position (it moved or vanished in between).
            $reference = $before ?? $after;

            if ($reference !== null) {
                $current = static::query()->lockForUpdate()->find($reference->getKey());

                if ($current === null || $current->parent_id !== $parentId || $current->getKey() === $this->getKey()) {
                    throw new LogicException('The drop position is no longer valid.');
                }

                $before = $before === null ? null : $current;
                $after = $after === null ? null : $current;
            }

            if ($before !== null) {
                $this->insertBeforeNode($before);
            } elseif ($after !== null) {
                $this->insertAfterNode($after);
            } elseif ($parentId === null) {
                $this->makeRoot()->save();
            } else {
                static::query()->findOrFail($parentId)->appendNode($this);
            }
        });
    }

    /**
     * Codes (in the order given, default language excluded) for which the title or the slug
     * is blank. Reads the raw maps with explicit codes, never the staff locale; no query.
     * Mirrored client side by `missingPageLanguages` in `translations.ts`.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    public function missingLanguages(array $codes): array
    {
        $default = Languages::defaultCode();
        $titles = (array) $this->title;
        $slugs = (array) $this->slug;
        $filled = fn (array $map, string $code): bool => is_string($map[$code] ?? null) && trim($map[$code]) !== '';

        return array_values(array_filter(
            $codes,
            fn (string $code): bool => $code !== $default && ! ($filled($titles, $code) && $filled($slugs, $code)),
        ));
    }

    /**
     * Whether this page or any descendant (by `parent_id` adjacency) is published.
     */
    public function subtreeHasPublished(): bool
    {
        $ids = [$this->getKey()];

        if ($this->status === PageStatus::Published) {
            return true;
        }

        for ($depth = 0; $depth < 20 && $ids !== []; $depth++) {
            $children = static::query()->whereIn('parent_id', $ids)->get(['id', 'status']);

            if ($children->contains(fn (Page $child): bool => $child->status === PageStatus::Published)) {
                return true;
            }

            $ids = $children->modelKeys();
        }

        return false;
    }

    /**
     * Path per language code, e.g. {"en": "services/composite", "de": "leistungen/verbund"}.
     * With a `id => Page` map the parent chain is taken from it instead of lazy loading.
     *
     * @param  SupportCollection<int, Page>|null  $known
     * @param  list<string>|null  $codes  Languages to compute for; read once by callers that loop over pages.
     * @return array<string, string>
     */
    public function computePaths(?SupportCollection $known = null, ?array $codes = null): array
    {
        if ($known !== null) {
            $node = $this;
            $guard = 0;

            while ($node->parent_id !== null && $guard++ < 20) {
                $parent = $known->get($node->parent_id);
                $node->setRelation('parent', $parent);

                if ($parent === null) {
                    break;
                }

                $node = $parent;
            }
        }

        $paths = [];

        foreach ($codes ?? Languages::codes() as $code) {
            $paths[$code] = $this->path($code);
        }

        return $paths;
    }

    /**
     * Recomputes `paths` for this page and all its descendants in one transaction.
     */
    public function refreshPaths(): void
    {
        DB::transaction(function (): void {
            $known = collect([$this->getKey() => $this]);
            $this->unsetRelation('parent');

            $cursor = $this;
            $guard = 0;

            while ($cursor->parent_id !== null && $guard++ < 20) {
                $parent = static::query()->find($cursor->parent_id);
                $cursor->setRelation('parent', $parent);

                if ($parent === null) {
                    break;
                }

                $known->put($parent->getKey(), $parent);
                $cursor = $parent;
            }

            $descendants = [];
            $level = [$this->getKey()];

            for ($depth = 0; $depth < 20 && $level !== []; $depth++) {
                $children = static::query()->whereIn('parent_id', $level)->get();

                foreach ($children as $child) {
                    $child->setRelation('parent', $known->get($child->parent_id));
                    $known->put($child->getKey(), $child);
                    $descendants[] = $child;
                }

                $level = $children->modelKeys();
            }

            $codes = Languages::codes();
            $paths = $this->computePaths(codes: $codes);

            // Only the column: the saved listener runs before Eloquent syncs the
            // original attributes, so saving the model here would rewrite them all.
            if ($this->paths !== $paths) {
                static::query()->toBase()->where('id', $this->getKey())->update(['paths' => json_encode($paths)]);
                $this->setAttribute('paths', $paths);
                $this->syncOriginalAttribute('paths');
            }

            foreach ($descendants as $descendant) {
                $descendant->writePaths($descendant->computePaths(codes: $codes));
            }
        });
    }

    /**
     * Recomputes `paths` of every page; returns how many rows changed.
     */
    public static function rebuildPaths(): int
    {
        $pages = static::query()->defaultOrder()->get()->keyBy('id');
        $changed = 0;
        $codes = Languages::codes();

        foreach ($pages as $page) {
            $page->setRelation('parent', $pages->get($page->parent_id));
        }

        foreach ($pages as $page) {
            if ($page->writePaths($page->computePaths(codes: $codes))) {
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, string>  $paths
     */
    private function writePaths(array $paths): bool
    {
        if ($this->paths === $paths) {
            return false;
        }

        $this->forceFill(['paths' => $paths])->saveQuietly();

        return true;
    }

    /**
     * Preloads the ancestor chain `path()` walks, so listing pages needs no
     * query per row. Chains deeper than {@see self::ANCESTOR_DEPTH} fall back to lazy loading.
     *
     * @param  Builder<Page>  $query
     */
    public function scopeWithAncestors(Builder $query): void
    {
        $query->with(implode('.', array_fill(0, self::ANCESTOR_DEPTH, 'parent')));
    }

    /**
     * @return array<string, mixed>
     */
    public function heroFor(?string $locale = null): array
    {
        $hero = $this->hero ?? [];

        return $hero[$locale ?? app()->getLocale()]
            ?? $hero[Languages::defaultCode()]
            ?? [];
    }

    /**
     * Ids of every media file referenced from this page's blocks and hero (all languages).
     *
     * @return array<int, int>
     */
    public function referencedMediaIds(): array
    {
        $ids = [];

        foreach ($this->blocks ?? [] as $blocks) {
            foreach ($blocks as $block) {
                array_push($ids, ...BlockRegistry::mediaIds($block['type'] ?? '', $block['data'] ?? []));
            }
        }

        foreach ($this->hero ?? [] as $hero) {
            array_push($ids, ...Hero::mediaIds((array) $hero));
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * The block list for one language, falling back to the default language's
     * list while that translation has no blocks yet. Each language owns its
     * own list, so structure can differ between languages.
     *
     * @return list<array{id: string, type: string, enabled: bool, data: array<string, mixed>}>
     */
    public function blocksFor(?string $locale = null): array
    {
        $blocks = $this->blocks ?? [];

        return $blocks[$locale ?? app()->getLocale()]
            ?? $blocks[Languages::defaultCode()]
            ?? [];
    }

    /**
     * Other pages whose image blocks (any language, enabled or not) reference
     * one of this page's own images. Deleting this page would delete those
     * files and leave the other blocks pointing at nothing.
     *
     * @return Collection<int, Page>
     */
    public function pagesReferencingOwnMedia(): Collection
    {
        $own = $this->getMedia(config('lunar.media.collection'))->pluck('id')->map(fn ($id) => (int) $id);

        if ($own->isEmpty()) {
            return new Collection;
        }

        return static::query()
            ->whereKeyNot($this->getKey())
            ->get()
            ->filter(fn (Page $other): bool => array_intersect($other->referencedMediaIds(), $own->all()) !== [])
            ->values();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Public path of the page: ancestor slugs plus its own, e.g. "leistungen/composite". The root page is "".
     */
    public function path(?string $locale = null): string
    {
        $segments = [];
        $page = $this;
        $guard = 0;

        while ($page !== null && $guard++ < 20) {
            array_unshift($segments, $page->slugSegment($locale));
            $page = $page->parent;
        }

        // The root "home" page is the empty path and never a prefix of its children.
        if ($segments[0] === 'home') {
            array_shift($segments);
        }

        return implode('/', array_filter($segments, fn (string $segment) => $segment !== ''));
    }

    /**
     * One path segment. With a locale: that language's slug, else the default language's slug,
     * never the staff UI locale and never an arbitrary first value (no mixed-language paths).
     */
    private function slugSegment(?string $locale): string
    {
        if ($locale === null) {
            return (string) $this->translate('slug', $locale);
        }

        $slugs = (array) $this->getAttribute('slug');

        return (string) (($slugs[$locale] ?? '') ?: ($slugs[Languages::defaultCode()] ?? ''));
    }

    /**
     * Absolute storefront URL of the page in one language (default language when omitted).
     * Null while the page is not published (it would 404) or when the host app binds no
     * StorefrontUrlResolver.
     */
    public function url(?string $locale = null): ?string
    {
        if ($this->status !== PageStatus::Published || ! app()->bound(StorefrontUrlResolver::class)) {
            return null;
        }

        return app(StorefrontUrlResolver::class)->url(
            $this->path($locale ?? Languages::defaultCode()),
            $locale,
        );
    }

    public function publish(): void
    {
        $this->status = PageStatus::Published;
        $this->published_at ??= now();
        $this->save();
    }

    public function unpublish(): void
    {
        $this->status = PageStatus::Draft;
        $this->save();
    }
}
