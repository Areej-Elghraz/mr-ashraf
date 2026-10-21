<?php

namespace App\Http\Requests\Product;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class ProductIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $priceRanges = $this->input('price_ranges', []);

        // A malformed (non-array) value is left to the `array` rules (422), never iterated.
        if (! is_array($priceRanges)) {
            return;
        }

        foreach ($priceRanges as &$range) {
            if (is_array($range) && isset($range['max']) && ! isset($range['min'])) {
                $range['min'] = 0;
            }
        }

        $this->merge([
            'price_ranges' => $priceRanges,
        ]);
    }

    public function rules(): array
    {
        return [
            'search' => LimitPolicy::searchRules(),
            'supplier_ids' => LimitPolicy::filterArrayRules(),
            'supplier_ids.*' => 'integer',
            'category_ids' => LimitPolicy::filterArrayRules(),
            'category_ids.*' => 'integer',
            'price_ranges' => LimitPolicy::filterArrayRules(),
            'price_ranges.*' => 'array',
            'price_ranges.*.min' => 'nullable|numeric|min:0',
            'price_ranges.*.max' => 'nullable|numeric|min:0|gte:price_ranges.*.min',
            'new' => 'nullable|boolean',
            'featured' => 'nullable|boolean',
            'limit' => LimitPolicy::collectionLimitRules(),
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:supplier,category,images,mainImage,galleryImages,deliveryAreas',
            // One Featured evaluation time per cursor traversal: a continuation page must send
            // back the featured_reference_time returned by the first page.
            'featured_reference_time' => 'nullable|integer|min:0|required_with:cursor',
            'paginate' => 'nullable|boolean',
        ];
    }
}
