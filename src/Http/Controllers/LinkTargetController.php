<?php

namespace LunarContentPages\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lunar\Core\Models\Collection;
use Lunar\Core\Models\Product;
use LunarContentPages\Support\Languages;

/**
 * Typeahead behind the menu editor's TargetPickerDialog. Kinds are plural (`products`,
 * `collections`) because the dialog translates its chips with `discounts.kind_*`.
 */
class LinkTargetController
{
    private const int PER_KIND = 10;

    private const array KINDS = ['products', 'collections'];

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kinds' => ['nullable', 'array'],
            'kinds.*' => ['string', 'in:'.implode(',', self::KINDS)],
        ]);

        $kinds = $validated['kinds'] ?? self::KINDS;
        $term = (string) ($validated['q'] ?? '');
        $like = '%'.Str::replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
        $rows = collect();

        if (in_array('products', $kinds, true)) {
            $rows = $rows->concat($this->products($term, $like));
        }

        if (in_array('collections', $kinds, true)) {
            $rows = $rows->concat($this->collections($term, $like));
        }

        return response()->json(['data' => $rows->values()]);
    }

    /**
     * `name` is a `{code: value}` JSON column: matching the raw text would also hit language
     * codes and JSON punctuation (typing "en" would list every product), so the default
     * language value is extracted with the driver's own JSON path syntax.
     */
    private function nameLike(string $code): string
    {
        return DB::connection()->getQueryGrammar()->wrap('name->'.$code).' like ?';
    }

    /**
     * @return array<int, array{kind: string, id: int, label: string, hint: ?string}>
     */
    private function products(string $term, string $like): array
    {
        $default = Languages::defaultCode();

        return Product::query()
            ->with('variants:id,product_id,sku')
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw($this->nameLike($default)." escape '!'", [$like])
                ->orWhereHas('variants', fn ($query) => $query->whereRaw("sku like ? escape '!'", [$like]))))
            ->orderBy('id')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Product $product): array => [
                'kind' => 'products',
                'id' => $product->id,
                'label' => $product->translate('name', $default) ?? '',
                'hint' => $product->variants->first()?->sku,
            ])
            ->all();
    }

    /**
     * @return array<int, array{kind: string, id: int, label: string, hint: ?string}>
     */
    private function collections(string $term, string $like): array
    {
        $default = Languages::defaultCode();

        return Collection::query()
            ->with('group:id,name')
            ->when($term !== '', fn ($query) => $query->whereRaw($this->nameLike($default)." escape '!'", [$like]))
            ->orderBy('id')
            ->limit(self::PER_KIND)
            ->get()
            ->map(fn (Collection $collection): array => [
                'kind' => 'collections',
                'id' => $collection->id,
                'label' => $collection->translate('name', $default) ?? '',
                'hint' => $collection->group?->name,
            ])
            ->all();
    }
}
