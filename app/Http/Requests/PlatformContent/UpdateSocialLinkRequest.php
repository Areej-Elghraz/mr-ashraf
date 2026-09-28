<?php

namespace App\Http\Requests\PlatformContent;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSocialLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'url' => 'nullable|url|max:255',
            'is_visible' => 'required|boolean',
        ];
    }
}
