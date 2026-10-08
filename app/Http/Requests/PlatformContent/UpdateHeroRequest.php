<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\Hero;
use App\Support\ImagePolicy;
use Illuminate\Foundation\Http\FormRequest;

class UpdateHeroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // The first save (Hero not configured yet) fills the complete Hero: every field is
        // required. Afterwards any subset may be sent; omitted fields (including the image)
        // keep their current value. A submitted value can never be empty: blank strings become
        // null (TrimStrings + ConvertEmptyStringsToNull) and null fails `string` / the image
        // rule (no `nullable`).
        $presence = Hero::current()?->isConfigured() ? 'sometimes' : 'required';

        return [
            'title' => [$presence, 'string', 'max:30'],
            'description' => [$presence, 'string', 'max:70'],
            'image' => [$presence, ImagePolicy::rule()],
        ];
    }
}
