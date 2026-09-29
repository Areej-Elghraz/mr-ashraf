<?php

namespace App\Http\Requests\Category;

use App\Models\Category;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            // Only an active top-level Category can be a Parent (hidden-but-active is valid).
            'parent_id' => ['nullable', Category::validParentRule()],
            // Parent: image required. Child: optional (null, no placeholder).
            'image' => [
                Rule::requiredIf(empty($this->input('parent_id'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            'is_visible' => 'nullable|boolean',
        ];
    }
}
