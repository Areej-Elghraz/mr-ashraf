<?php

namespace App\Http\Requests\Category;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $category = $this->route('category');

        return [
            'name' => 'sometimes|string|max:255',
            'parent_id' => 'nullable|exists:categories,id',
            'image' => [
                'nullable',
                function ($attribute, $value, $fail) use ($category) {
                    $parentId = $this->has('parent_id') ? $this->input('parent_id') : ($category ? $category->parent_id : null);
                    $isParent = empty($parentId);

                    if ($isParent && empty($value) && empty($category?->image)) {
                        $fail('صورة القسم الرئيسي مطلوبة.');
                    }
                },
                'image',
                'mimes:jpeg,png,jpg,webp',
                'max:2048',
            ],
            'is_visible' => 'nullable|boolean',
        ];
    }
}
