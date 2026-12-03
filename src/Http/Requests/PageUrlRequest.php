<?php

namespace LunarContentPages\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Lunar\Core\Models\Language;
use Lunar\Core\Models\Url;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;
use LunarContentPages\Support\PagePlacement;

/**
 * Store and update rules for one of a page's Lunar url rows. Same fields as Lunar's own
 * product URL request, with the page rules on top: a slug is one path segment and unique
 * among the siblings of its parent. Additional rows in one language are alias slugs.
 */
class PageUrlRequest extends FormRequest
{
    public function authorize(): bool
    {
        $url = $this->route('url');

        // A row is only reachable through its own page: checked before the rules run.
        abort_if($url instanceof Url && ($url->element_type !== $this->page()->getMorphClass() || (int) $url->element_id !== $this->page()->getKey()), 404);

        return $this->user()?->can(ContentPagesSection::PERMISSION) ?? false;
    }

    /**
     * A row never changes language: an edit always keeps the language of the stored row.
     */
    protected function prepareForValidation(): void
    {
        if ($url = $this->route('url')) {
            $this->merge(['language_id' => $url->language_id]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'language_id' => [
                'required',
                'integer',
                Rule::exists((new Language)->getTable(), 'id'),
            ],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash:ascii',
                fn (string $attribute, mixed $value, Closure $fail) => $this->validateSlug((string) $value, $fail),
            ],
            'default' => ['nullable', 'boolean'],
        ];
    }

    private function validateSlug(string $slug, Closure $fail): void
    {
        $code = Language::query()->whereKey($this->integer('language_id'))->value('code');

        if ($code === null) {
            return;
        }

        $page = $this->page();

        if ($error = PagePlacement::slugError($page, $page->parent_id, $code, $slug)) {
            $fail($error);

            return;
        }

        $duplicated = $page->urls()
            ->where('language_id', $this->integer('language_id'))
            ->where('slug', $slug)
            ->when($this->route('url'), fn ($query, Url $url) => $query->whereKeyNot($url->getKey()))
            ->exists();

        if ($duplicated) {
            $fail(__('content-pages::pages.slug_already_used'));
        }
    }

    private function page(): Page
    {
        return $this->route('page');
    }
}
