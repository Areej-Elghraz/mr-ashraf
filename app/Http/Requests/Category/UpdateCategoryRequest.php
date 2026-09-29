<?php

namespace App\Http\Requests\Category;

use App\Models\Category;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            // Only an active top-level Category can be a Parent (hidden-but-active is valid).
            'parent_id' => ['nullable', Category::validParentRule()],
            // Omitted image preserves the current one. A Category that ENDS as a Parent
            // (including Child -> Parent conversion) must have an image: required only
            // when it has none yet. requiredIf is implicit, so it also runs when omitted.
            'image' => [
                Rule::requiredIf(function () use ($category) {
                    $finalParentId = $this->has('parent_id')
                        ? $this->input('parent_id')
                        : $category?->parent_id;

                    return empty($finalParentId) && empty($category?->image);
                }),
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
            'image.required' => 'صورة القسم الرئيسي مطلوبة.',
        ];
    }
}
