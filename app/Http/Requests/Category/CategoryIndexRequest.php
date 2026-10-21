<?php

namespace App\Http\Requests\Category;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class CategoryIndexRequest extends FormRequest
{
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
            'parent_id' => 'nullable|integer|exists:categories,id',
            'parent_only' => 'nullable|boolean',
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:children,parent,products',
            'children_limit' => LimitPolicy::previewLimitRules(),
            'products_limit' => LimitPolicy::previewLimitRules(),
        ];
    }
}
