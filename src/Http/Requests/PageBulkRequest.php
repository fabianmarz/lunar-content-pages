<?php

namespace LunarContentPages\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PageBulkRequest extends FormRequest
{
    /**
     * The route middleware already gates on the manage-pages permission.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ids that no longer exist are intentionally not validated: a batch must
     * not fail because another editor deleted one of the rows meanwhile.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
        ];
    }
}
