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
            'url' => 'nullable|url|max:'.config('mr_ashraf.validation.link_url_max'),
            'is_visible' => 'required|boolean',
        ];
    }
}
