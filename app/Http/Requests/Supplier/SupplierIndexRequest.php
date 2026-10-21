<?php

namespace App\Http\Requests\Supplier;

use App\Support\LimitPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;

class SupplierIndexRequest extends FormRequest
{
    /** Ids of `category_ids` present in `categories`, read once per request (see below). */
    private ?array $existingCategoryIds = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => LimitPolicy::searchRules(),
            'limit' => LimitPolicy::collectionLimitRules(),
            'paginate' => 'nullable|boolean',
            'category_ids' => LimitPolicy::filterArrayRules(),
            'category_ids.*' => ['integer', $this->categoryExists()],
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:categories,products',
            'categories_limit' => LimitPolicy::previewLimitRules(),
            'products_limit' => LimitPolicy::previewLimitRules(),
        ];
    }

    /**
     * Same semantics, error key (`category_ids.N`) and message as `exists:categories,id` (any
     * categories row, soft-deleted included), but ONE query for the whole array instead of one
     * per element.
     */
    private function categoryExists(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if ($this->existingCategoryIds === null) {
                $ids = array_values(array_filter(
                    (array) $this->input('category_ids', []),
                    fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false,
                ));

                $this->existingCategoryIds = $ids === []
                    ? []
                    : DB::table('categories')->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
            }

            $id = filter_var($value, FILTER_VALIDATE_INT);

            if ($id === false || ! in_array($id, $this->existingCategoryIds, true)) {
                $fail('validation.exists')->translate();
            }
        };
    }
}
