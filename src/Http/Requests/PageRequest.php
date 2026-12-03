<?php

namespace LunarContentPages\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LunarContentPages\Blocks\BlockRegistry;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Hero;
use LunarContentPages\Models\Page;
use LunarContentPages\PageStatus;
use LunarContentPages\Support\Languages;
use LunarContentPages\Support\PagePlacement;

class PageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can(ContentPagesSection::PERMISSION) ?? false;
    }

    /**
     * Derive each language's slug from its title when the editor leaves it
     * blank, and drop empty translations so the stored maps stay normalised.
     * An existing page's slugs are edited as Lunar url rows, so a save that
     * carries no `slug` leaves them alone.
     */
    protected function prepareForValidation(): void
    {
        $titles = array_filter((array) $this->input('title'), fn ($value) => filled($value));

        if (! $this->slugIsSubmitted()) {
            $this->merge(['title' => $titles]);

            return;
        }

        $slugs = array_filter((array) $this->input('slug'), fn ($value) => filled($value));

        foreach ($titles as $code => $title) {
            $slugs[$code] ??= Str::slug((string) $title);
        }

        $this->merge(['title' => $titles, 'slug' => array_filter($slugs, fn ($value) => filled($value))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $default = Languages::defaultCode();

        return [
            'title' => ['required', 'array:'.implode(',', Languages::codes())],
            "title.{$default}" => ['required', 'string', 'max:255'],
            'title.*' => ['string', 'max:255'],
            'parent_id' => [
                'nullable',
                'bail',
                'integer',
                'exists:pages,id',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateParent((int) $value, $fail),
            ],
            ...$this->slugRules($default),
            'status' => ['sometimes', Rule::enum(PageStatus::class)],
            'published_at' => ['nullable', 'date'],
            'blocks' => ['sometimes', 'array:'.implode(',', Languages::codes())],
            'blocks.*' => ['array'],
            'blocks.*.*.id' => ['required', 'string'],
            'blocks.*.*.type' => ['required', 'string', Rule::in(array_keys(BlockRegistry::types()))],
            'blocks.*.*.enabled' => ['required', 'boolean'],
            'blocks.*.*.data' => ['required', 'array'],
            'hero' => ['sometimes', 'array:'.implode(',', Languages::codes())],
            'hero.*' => ['array'],
            ...$this->heroRules(),
            ...$this->blockDataRules(),
        ];
    }

    /**
     * Slugs are required on create. An update validates them only when it carries them.
     *
     * @return array<string, array<int, mixed>>
     */
    private function slugRules(string $default): array
    {
        if (! $this->slugIsSubmitted()) {
            return [];
        }

        return [
            'slug' => ['required', 'array:'.implode(',', Languages::codes())],
            "slug.{$default}" => ['required'],
            'slug.*' => [
                'string',
                'max:255',
                'alpha_dash:ascii',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateSlug($attribute, $value, $fail),
            ],
        ];
    }

    private function slugIsSubmitted(): bool
    {
        return ! ($this->route('page') instanceof Page) || $this->has('slug');
    }

    /**
     * Moving a page under another parent must not make one of its stored slugs collide there.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $page = $this->route('page');

                if (! $page instanceof Page || $this->slugIsSubmitted() || ! $this->exists('parent_id') || $validator->errors()->has('parent_id')) {
                    return;
                }

                $errors = PagePlacement::slugErrors($page, $this->effectiveParentId(), (array) $page->slug);

                if ($errors !== []) {
                    $validator->errors()->add('parent_id', reset($errors));
                }
            },
        ];
    }

    /**
     * Expand `hero.CODE.*` rules for every submitted language.
     *
     * @return array<string, array<int, mixed>>
     */
    private function heroRules(): array
    {
        $rules = [];

        foreach (array_keys((array) $this->input('hero', [])) as $code) {
            foreach (Hero::rules() as $field => $fieldRules) {
                $rules["hero.{$code}.{$field}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /**
     * The parent must exist outside the edited page's own subtree and leave room
     * for the page plus its descendants within Page::MAX_DEPTH levels.
     */
    private function validateParent(int $parentId, Closure $fail): void
    {
        if ($error = PagePlacement::parentError($this->route('page'), $parentId)) {
            $fail($error);
        }
    }

    /**
     * The parent the page will have after saving: the submitted one when the
     * key is present, otherwise the stored one (null = top level).
     */
    private function effectiveParentId(): ?int
    {
        $page = $this->route('page');

        if ($page instanceof Page && ! $this->exists('parent_id')) {
            return $page->parent_id;
        }

        return $this->filled('parent_id') ? $this->integer('parent_id') : null;
    }

    /**
     * Slugs are unique per language and per parent: the same slug may exist in
     * two languages or under two parents, but never twice among siblings. The
     * children of the root home page have no path prefix, so they count as top
     * level: they share one namespace with the real top-level pages, and a
     * top-level slug must not equal a language code, which `{locale}` would shadow.
     */
    private function validateSlug(string $attribute, mixed $value, Closure $fail): void
    {
        if ($error = PagePlacement::slugError($this->route('page'), $this->effectiveParentId(), Str::after($attribute, 'slug.'), (string) $value)) {
            $fail($error);
        }
    }

    /**
     * Expand `blocks.CODE.N.data.*` rules for every submitted block according to
     * its declared type — unknown types are already rejected above, so an
     * unregistered type yields no data rules of its own.
     *
     * @return array<string, array<int, string|ValidationRule>>
     */
    private function blockDataRules(): array
    {
        $rules = [];

        foreach ((array) $this->input('blocks', []) as $code => $blocks) {
            foreach ((array) $blocks as $index => $block) {
                $type = $block['type'] ?? null;

                if (is_string($type) && BlockRegistry::has($type)) {
                    foreach (BlockRegistry::rules($type) as $field => $fieldRules) {
                        $rules["blocks.{$code}.{$index}.data.{$field}"] = $fieldRules;
                    }
                }
            }
        }

        return $rules;
    }
}
