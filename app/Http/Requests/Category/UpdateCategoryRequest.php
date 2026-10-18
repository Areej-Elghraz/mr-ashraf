<?php

namespace App\Http\Requests\Category;

use App\Models\Category;
use App\Rules\MaxLengthUnlessUnchanged;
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
            // An unchanged legacy name longer than the limit still passes; new names must fit.
            'name' => [
                'sometimes',
                'string',
                new MaxLengthUnlessUnchanged(config('mr_ashraf.content_limits.category_name'), $category?->getRawOriginal('name')),
            ],
            // Only an active top-level Category can be a Parent (hidden-but-active is valid).
            'parent_id' => ['nullable', Category::validParentRule()],
            // Omitted image preserves the current one. A Category that ENDS as a Parent
            // (including Child -> Parent conversion) must have an image: required only
            // when it has none yet. requiredIf is implicit, so it also runs when omitted.
            'image' => [
                Rule::requiredIf(fn () => $this->endsAsParent() && empty($category?->image)),
                'nullable',
                ImagePolicy::rule(),
            ],
            // Optional for a Category that stays a Parent (a legacy Parent without one can
            // still be updated). Child -> Parent needs a stored or uploaded cover. A Child
            // never receives one; a cover kept from an earlier Parent state stays stored.
            'catalog_cover' => [
                Rule::requiredIf(fn () => $this->endsAsParent()
                    && $category?->parent_id !== null
                    && empty($category?->catalog_cover)),
                Rule::prohibitedIf(fn () => ! $this->endsAsParent()),
                'nullable',
                ImagePolicy::rule(),
            ],
            'is_visible' => 'nullable|boolean',
        ];
    }

    private function endsAsParent(): bool
    {
        $finalParentId = $this->has('parent_id')
            ? $this->input('parent_id')
            : $this->route('category')?->parent_id;

        return empty($finalParentId);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'صورة القسم الرئيسي مطلوبة.',
            'catalog_cover.required' => 'غلاف الكتالوج مطلوب للقسم الرئيسي.',
            'catalog_cover.prohibited' => 'غلاف الكتالوج متاح للأقسام الرئيسية فقط.',
        ];
    }
}
