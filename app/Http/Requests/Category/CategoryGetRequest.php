<?php

namespace App\Http\Requests\Category;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class CategoryGetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'includes' => 'nullable|array',
            'includes.*' => 'string|in:children,parent,products',
            'children_limit' => LimitPolicy::previewLimitRules(),
            'products_limit' => LimitPolicy::previewLimitRules(),
        ];
    }
}
