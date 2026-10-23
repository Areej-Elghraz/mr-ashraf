<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\About;
use App\Rules\MaxLengthUnlessUnchanged;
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
            'name' => 'nullable|string|max:'.config('mr_ashraf.validation.about_name_max'),
            // An unchanged legacy bio longer than the limit stays editable.
            'bio' => ['nullable', 'string', new MaxLengthUnlessUnchanged((int) config('mr_ashraf.validation.about_bio_max'), About::query()->value('bio'))],
            // The configured About must have an image: required while none exists yet;
            // omitted => existing image preserved; supplied => replaced safely.
            'image' => [
                Rule::requiredIf(fn () => empty(About::query()->value('image'))),
                'nullable',
                ImagePolicy::rule(),
            ],
            'experience_start_year' => 'nullable|integer|min:'.config('mr_ashraf.validation.about_experience_start_year_min').'|max:'.date('Y'),
        ];
    }
}
