<?php

namespace LunarContentPages\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LunarContentPages\ContentPagesSection;
use LunarContentPages\Models\Menu;

class MenuStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(ContentPagesSection::PERMISSION) ?? false;
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'handle' => self::handleRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::handleMessages();
    }

    /**
     * Handle rules shared by the create form and the tree save.
     *
     * @return array<int, ValidationRule|string>
     */
    public static function handleRules(?Menu $ignore = null): array
    {
        return [
            'required',
            'string',
            'max:'.Menu::MAX_HANDLE_LENGTH,
            'regex:/^'.Menu::HANDLE_PATTERN.'$/',
            Rule::unique('menus', 'handle')->ignore($ignore?->getKey()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function handleMessages(): array
    {
        return [
            'handle.regex' => __('content-pages::pages.menu_handle_invalid'),
        ];
    }
}
