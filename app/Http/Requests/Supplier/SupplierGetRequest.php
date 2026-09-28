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
            'includes.*' => 'string|in:categories',
            'categories_limit' => LimitPolicy::previewLimitRules(),
        ];
    }
}
