<?php

namespace LunarContentPages\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Lunar\Core\Models\Collection;
use Lunar\Core\Models\Product;

/**
 * An entry of a Menu: a custom link or a link to a page, product or collection, nestable.
 *
 * `label` and `url` are `{language code: value}` maps; a null label inherits the target title.
 * `linkable_type` is a plain alias column (`page`, `product`, `collection`) resolved through
 * TARGETS, not a `morphTo`: `page` is deliberately not in the Eloquent morph map, because
 * aliasing Page would change the `model_type` of its existing media rows.
 */
class NavigationItem extends Model
{
    public const array TYPES = ['link', 'page', 'product', 'collection'];

    /** @var array<string, class-string<Model>> */
    public const array TARGETS = [
        'page' => Page::class,
        'product' => Product::class,
        'collection' => Collection::class,
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'label' => 'array',
            'url' => 'array',
            'new_tab' => 'boolean',
        ];
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('position');
    }
}
