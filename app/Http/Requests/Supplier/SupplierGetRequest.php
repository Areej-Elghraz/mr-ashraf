<?php

namespace App\Http\Requests\Supplier;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class SupplierGetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'includes' => 'nullable|array',
            // Same approved to-many includes as the Supplier Index (bounded previews).
            'includes.*' => 'string|in:categories,products',
            'categories_limit' => LimitPolicy::previewLimitRules(),
            'products_limit' => LimitPolicy::previewLimitRules(),
        ];
    }

    /**
     * Includes prepared by Supplier::prepareResourceContext (`categories` is derived
     * separately through SupplierService::loadDerivedCategories).
     *
     * @return array<int, string>
     */
    public function contextIncludes(): array
    {
        return array_values(array_intersect((array) $this->input('includes', []), ['products']));
    }

    public function wantsCategories(): bool
    {
        return in_array('categories', (array) $this->input('includes', []), true);
    }

    /**
     * @return array<string, int>
     */
    public function previewLimits(): array
    {
        return LimitPolicy::previewLimits($this, ['products']);
    }
}
