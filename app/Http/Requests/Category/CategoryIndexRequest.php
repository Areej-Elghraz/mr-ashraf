<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;

class CategoryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'parent_id' => 'nullable|integer|exists:categories,id',
            'search' => 'nullable|string',
            'limit' => 'nullable|integer|min:1|max:100',
            'paginate' => 'nullable|boolean',
            'parent_only' => 'nullable|boolean',
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:children,parent',
        ];
    }
}
