<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\About;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            // The configured About must have an image: required while none exists yet;
            // omitted => existing image preserved; supplied => replaced safely.
            'image' => [
                Rule::requiredIf(fn () => empty(About::query()->value('image'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            'experience_start_year' => 'nullable|integer|min:1900|max:'.date('Y'),
        ];
    }
}
