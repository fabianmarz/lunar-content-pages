<?php

namespace LunarContentPages\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Page;
use LunarContentPages\Support\PagePlacement;

class PageMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(ContentPagesSection::PERMISSION) ?? false;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer', 'exists:pages,id'],
            'before_id' => ['nullable', 'integer', 'exists:pages,id', 'prohibits:after_id'],
            'after_id' => ['nullable', 'integer', 'exists:pages,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_id.exists' => __('content-pages::pages.move_invalid'),
            'before_id.exists' => __('content-pages::pages.move_invalid_reference'),
            'after_id.exists' => __('content-pages::pages.move_invalid_reference'),
        ];
    }

    public function parentId(): ?int
    {
        return $this->filled('parent_id') ? $this->integer('parent_id') : null;
    }

    public function beforePage(): ?Page
    {
        return $this->filled('before_id') ? Page::query()->findOrFail($this->integer('before_id')) : null;
    }

    public function afterPage(): ?Page
    {
        return $this->filled('after_id') ? Page::query()->findOrFail($this->integer('after_id')) : null;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                /** @var Page $page */
                $page = $this->route('page');
                $parentId = $this->parentId();

                foreach (['before_id', 'after_id'] as $key) {
                    if (! $this->filled($key)) {
                        continue;
                    }

                    $referenceId = $this->integer($key);
                    $referenceParentId = Page::query()->whereKey($referenceId)->value('parent_id');

                    if ($referenceId === $page->getKey() || $referenceParentId !== $parentId) {
                        $validator->errors()->add($key, __('content-pages::pages.move_invalid_reference'));

                        return;
                    }
                }

                // Reordering within the same parent changes no slug namespace, so legacy
                // duplicates there must never block it.
                if ($parentId === $page->parent_id) {
                    return;
                }

                if ($error = PagePlacement::parentError($page, $parentId)) {
                    $validator->errors()->add('parent_id', $error);

                    return;
                }

                foreach (PagePlacement::slugErrors($page, $parentId, (array) $page->slug) as $key => $error) {
                    $validator->errors()->add($key, $error);
                }
            },
        ];
    }

    /**
     * A drop is not part of a form: answer with the flash error toast and let
     * Inertia reload the unchanged tree instead of a 422.
     */
    protected function failedValidation(Validator $validator): never
    {
        throw new HttpResponseException(back()->with('error', $validator->errors()->first()));
    }
}
