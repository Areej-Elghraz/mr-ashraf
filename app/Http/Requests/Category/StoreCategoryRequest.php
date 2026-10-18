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
            // Parent: image required. Child: optional (null, no placeholder).
            'image' => [
                Rule::requiredIf(empty($this->input('parent_id'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            // Parent: catalog cover required. Child: never uploaded.
            'catalog_cover' => [
                Rule::requiredIf(empty($this->input('parent_id'))),
                Rule::prohibitedIf(! empty($this->input('parent_id'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            'is_visible' => 'nullable|boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catalog_cover.required' => 'غلاف الكتالوج مطلوب للقسم الرئيسي.',
            'catalog_cover.prohibited' => 'غلاف الكتالوج متاح للأقسام الرئيسية فقط.',
        ];
    }
}
