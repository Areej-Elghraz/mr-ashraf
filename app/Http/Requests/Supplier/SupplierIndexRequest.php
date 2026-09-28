<?php

namespace App\Http\Requests\Supplier;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class SupplierIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => 'nullable|string',
            'limit' => LimitPolicy::collectionLimitRules(),
            'paginate' => 'nullable|boolean',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'integer|exists:categories,id',
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:categories,products',
            'categories_limit' => LimitPolicy::previewLimitRules(),
            'products_limit' => LimitPolicy::previewLimitRules(),
        ];
    }
}
