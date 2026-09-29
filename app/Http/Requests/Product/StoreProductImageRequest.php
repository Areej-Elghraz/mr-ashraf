<?php

namespace App\Http\Requests\Product;

use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductImageRequest extends FormRequest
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
        return [
            'image' => ['required', ImagePolicy::rule()],
        ];
    }
}
