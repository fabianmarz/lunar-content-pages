<?php

namespace LunarContentPages\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Menu;
use LunarContentPages\Models\NavigationItem;
use LunarContentPages\Support\Languages;
use LunarContentPages\Support\MenuUrl;

/**
 * One Save of the menu editor: name, handle, revision and the whole tree as a flat ordered
 * list. `parent_key` points at the `key` of another item of the same payload (a temp key for
 * new items); the array order among siblings is the position.
 */
class MenuTreeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(ContentPagesSection::PERMISSION) ?? false;
    }

    /**
     * Drop empty label and url entries so stored maps stay normalised, and coerce the flag.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach (['label', 'url'] as $field) {
                if (! isset($item[$field]) || ! is_array($item[$field])) {
                    continue;
                }

                $item[$field] = array_filter($item[$field], fn (mixed $value): bool => $value !== null && ! (is_string($value) && trim($value) === ''));
                $item[$field] = $item[$field] === [] ? null : $item[$field];
            }

            $item['new_tab'] = filter_var($item['new_tab'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $items[$index] = $item;
        }

        $this->merge(['items' => $items]);
    }

    /**
     * @return array<string, array<int, Closure|ValidationRule|string>>
     */
    public function rules(): array
    {
        $codes = 'array:'.implode(',', Languages::codes());

        return [
            'name' => ['required', 'string', 'max:255'],
            'handle' => MenuStoreRequest::handleRules($this->route('menu')),
            'revision' => ['required', 'integer'],
            'items' => ['present', 'array', 'max:'.Menu::MAX_ITEMS],
            'items.*' => ['array'],
            'items.*.key' => ['required', 'string', 'max:64', 'distinct'],
            'items.*.parent_key' => ['nullable', 'string', 'max:64'],
            'items.*.type' => ['required', Rule::in(NavigationItem::TYPES)],
            'items.*.linkable_id' => ['nullable', 'integer', 'min:1'],
            'items.*.label' => ['nullable', $codes],
            'items.*.label.*' => ['string', 'max:255'],
            'items.*.url' => ['nullable', $codes],
            'items.*.url.*' => [
                'string',
                'max:2048',
                fn (string $attribute, mixed $value, Closure $fail) => is_string($value) && ! MenuUrl::isSafe($value)
                    ? $fail(__('content-pages::pages.menu_link_url_unsafe'))
                    : null,
            ],
            'items.*.new_tab' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...MenuStoreRequest::handleMessages(),
            'items.max' => __('content-pages::pages.menu_too_many_items', ['max' => Menu::MAX_ITEMS]),
        ];
    }

    /**
     * Cross-item checks, run only once every field is individually valid.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $items = array_values((array) $this->input('items', []));
                $default = Languages::defaultCode();
                $indexByKey = [];

                foreach ($items as $index => $item) {
                    $indexByKey[$item['key']] = $index;
                }

                foreach ($items as $index => $item) {
                    $this->checkPlacement($validator, $items, $indexByKey, $index);

                    if ($item['type'] === 'link') {
                        if (trim((string) ($item['label'][$default] ?? '')) === '') {
                            $validator->errors()->add("items.{$index}.label", __('content-pages::pages.menu_link_label_required'));
                        }

                        if (trim((string) ($item['url'][$default] ?? '')) === '') {
                            $validator->errors()->add("items.{$index}.url", __('content-pages::pages.menu_link_url_required'));
                        }

                        continue;
                    }

                    if (! empty($item['url'])) {
                        $validator->errors()->add("items.{$index}.url", __('content-pages::pages.menu_item_url_not_allowed'));
                    }

                    if (empty($item['linkable_id'])) {
                        $validator->errors()->add("items.{$index}.linkable_id", __('content-pages::pages.menu_target_missing'));
                    }
                }

                if ($validator->errors()->isEmpty()) {
                    $this->checkTargets($validator, $items);
                }
            },
        ];
    }

    /**
     * Unknown parent, self parent or cycle, and depth above Menu::MAX_DEPTH (a root is depth 1).
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, int>  $indexByKey
     */
    private function checkPlacement(Validator $validator, array $items, array $indexByKey, int $index): void
    {
        $parentKey = $items[$index]['parent_key'] ?? null;

        if ($parentKey === null) {
            return;
        }

        if (! isset($indexByKey[$parentKey])) {
            $validator->errors()->add("items.{$index}.parent_key", __('content-pages::pages.menu_item_parent_unknown'));

            return;
        }

        $depth = 1;
        $seen = [$items[$index]['key'] => true];

        while ($parentKey !== null) {
            if (isset($seen[$parentKey])) {
                $validator->errors()->add("items.{$index}.parent_key", __('content-pages::pages.menu_item_cycle'));

                return;
            }

            if (! isset($indexByKey[$parentKey])) {
                $validator->errors()->add("items.{$index}.parent_key", __('content-pages::pages.menu_item_parent_unknown'));

                return;
            }

            $seen[$parentKey] = true;
            $depth++;
            $parentKey = $items[$indexByKey[$parentKey]]['parent_key'] ?? null;
        }

        if ($depth > Menu::MAX_DEPTH) {
            $validator->errors()->add("items.{$index}.parent_key", __('content-pages::pages.menu_item_depth', ['max' => Menu::MAX_DEPTH]));
        }
    }

    /**
     * Target existence in one query per kind, never one per item.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function checkTargets(Validator $validator, array $items): void
    {
        foreach (NavigationItem::TARGETS as $type => $class) {
            $ids = [];

            foreach ($items as $index => $item) {
                if ($item['type'] === $type) {
                    $ids[$index] = (int) $item['linkable_id'];
                }
            }

            if ($ids === []) {
                continue;
            }

            $existing = $class::query()->whereIn('id', array_unique($ids))->pluck('id')->all();

            foreach ($ids as $index => $id) {
                if (! in_array($id, $existing, true)) {
                    $validator->errors()->add("items.{$index}.linkable_id", __('content-pages::pages.menu_target_missing'));
                }
            }
        }
    }
}
