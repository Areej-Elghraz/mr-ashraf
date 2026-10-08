<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\HeroBanner;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHeroBannerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // The first save creates the complete banner: every field is required. Afterwards any
        // subset may be sent; omitted fields (including the image) keep their current value.
        // A submitted value can never be empty: blank strings become null (TrimStrings +
        // ConvertEmptyStringsToNull) and null fails `string` / the image rule (no `nullable`).
        $presence = HeroBanner::current() === null ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'string', 'max:30'],
            'description' => [$presence, 'string', 'max:70'],
            'image' => [$presence, ImagePolicy::rule()],
        ];
    }
}
