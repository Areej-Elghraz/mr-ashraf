<?php

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Rules\MaxLengthUnlessUnchanged;
use App\Rules\MaxUtf8Bytes;
use App\Rules\TimezoneAwareDateTime;
use App\Support\DeliveryPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->product();
        $limits = config('mr_ashraf.content_limits');

        return [
            // An unchanged legacy name / description longer than the limit still passes.
            'name' => ['sometimes', 'string', new MaxLengthUnlessUnchanged($limits['product_name'], $product?->getRawOriginal('name'))],
            'supplier_id' => [
                'sometimes',
                Rule::exists('suppliers', 'id')->whereNull('deleted_at'),
            ],
            'category_id' => [
                'sometimes',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            // Omitted keeps the stored price; null or an empty value clears it (App\Support\ProductPrice).
            'price' => 'sometimes|nullable|numeric|min:0|max:'.config('mr_ashraf.validation.price_max'),
            'description' => [
                'nullable',
                'string',
                new MaxLengthUnlessUnchanged($limits['product_description'], $product?->getRawOriginal('description')),
                MaxUtf8Bytes::forTextColumn(),
            ],
            'delivery_available' => 'nullable|boolean',
            // Optional; the EFFECTIVE range (merged with the stored one) is checked in after().
            'delivery_from_days' => 'nullable|integer|min:0|max:2147483647',
            'delivery_to_days' => 'nullable|integer|min:0|max:2147483647',

            // Specifications (values; the limit is config('mr_ashraf.content_limits.product_specification_value'))
            ...$this->specificationRules($product),

            // Spec Visibilities
            'base_material_visible' => 'nullable|boolean',
            'color_visible' => 'nullable|boolean',
            'size_visible' => 'nullable|boolean',
            'style_pattern_visible' => 'nullable|boolean',
            'pieces_count_visible' => 'nullable|boolean',
            'manufacturing_origin_country_visible' => 'nullable|boolean',

            // Lifecycle and Featured
            'is_visible' => 'nullable|boolean',
            // Time-zone-aware ISO 8601 only (Z or offset); naive and date-only values are 422.
            'featured_from' => ['nullable', 'bail', new TimezoneAwareDateTime],
            'featured_until' => ['nullable', 'bail', new TimezoneAwareDateTime],

            // Delivery Areas
            'delivery_areas' => 'nullable|array',
            'delivery_areas.*' => 'exists:governorates,id',
        ];
    }

    /**
     * A stored legacy value longer than the limit passes when sent unchanged (e.g. a full
     * update payload); new or changed values must respect the limit. Omitted => untouched,
     * null => cleared (as before).
     *
     * @return array<string, array<int, mixed>>
     */
    private function specificationRules(?Product $product): array
    {
        $max = config('mr_ashraf.content_limits.product_specification_value');
        $rules = [];

        foreach (Product::SPECIFICATION_FIELDS as $field) {
            $rules[$field] = ['nullable', 'string', new MaxLengthUnlessUnchanged($max, $product?->getRawOriginal($field))];
        }

        return $rules;
    }

    /**
     * Delivery days: when the request sends either day field and delivery ends up available,
     * the effective range (an omitted side = the stored value, or none when delivery was off)
     * must be both-or-neither with from <= to. A request that sends no day field never fails
     * on a stored legacy range.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $product = $this->product();

                if ($product === null || $validator->errors()->has('delivery_available')
                    || (! $this->has(DeliveryPeriod::FROM) && ! $this->has(DeliveryPeriod::TO))) {
                    return;
                }

                $wasAvailable = (bool) $product->delivery_available;
                $available = $this->has('delivery_available') ? $this->boolean('delivery_available') : $wasAvailable;

                if (! $available) {
                    return; // ignored: delivery is not available => stored as NULL
                }

                $stored = fn (string $field) => $wasAvailable ? $product->getRawOriginal($field) : null;

                DeliveryPeriod::validate(
                    $validator,
                    $this->has(DeliveryPeriod::FROM) ? $this->input(DeliveryPeriod::FROM) : $stored(DeliveryPeriod::FROM),
                    $this->has(DeliveryPeriod::TO) ? $this->input(DeliveryPeriod::TO) : $stored(DeliveryPeriod::TO),
                );
            },
        ];
    }

    /**
     * withTrashed: an unchanged legacy value sent to a soft-deleted Product must pass
     * validation so the controller still answers 404 (it never edits trashed Products).
     */
    private function product(): ?Product
    {
        return Product::withTrashed()->find($this->route('product'));
    }
}
