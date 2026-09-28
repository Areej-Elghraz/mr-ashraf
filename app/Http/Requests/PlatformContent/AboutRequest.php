<?php

namespace App\Http\Requests\PlatformContent;

use Illuminate\Foundation\Http\FormRequest;

class AboutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'nullable|string|max:255',
            'bio' => 'nullable|string',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'experience_start_year' => 'nullable|integer|min:1900|max:'.date('Y'),
        ];
    }
}
