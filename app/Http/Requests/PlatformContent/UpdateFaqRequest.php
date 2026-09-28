<?php

namespace App\Http\Requests\PlatformContent;

use Illuminate\Foundation\Http\FormRequest;

class UpdateFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'question' => 'sometimes|string|max:255',
            'answer' => 'sometimes|string',
            'is_visible' => 'boolean',
        ];
    }
}
