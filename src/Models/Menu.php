<?php

namespace LunarContentPages\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named, global navigation (main, footer, ...) the storefront looks up by its unique handle.
 * Deleting a menu deletes its items through the foreign key cascade.
 */
class Menu extends Model
{
    public const string HANDLE_PATTERN = '[a-z0-9_-]+';

    public const int MAX_HANDLE_LENGTH = 64;

    public const int MAX_DEPTH = 3;

    public const int MAX_ITEMS = 300;

    /** @var list<string> */
    protected $fillable = [
        'handle',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(NavigationItem::class)->orderBy('position')->orderBy('id');
    }
}
