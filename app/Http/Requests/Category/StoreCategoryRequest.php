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
            // Parent and Child alike; config('mr_ashraf.content_limits.category_name').
            'name' => 'required|string|max:'.config('mr_ashraf.content_limits.category_name'),
            // Only an active top-level Category can be a Parent (hidden-but-active is valid).
            'parent_id' => ['nullable', Category::validParentRule()],
            // Parent: image required (it is also the Parent's catalog cover page). Child:
            // optional (null, no placeholder).
            'image' => [
                Rule::requiredIf(empty($this->input('parent_id'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            'is_visible' => 'nullable|boolean',
        ];
    }
}
