<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\ContactInformation;
use App\Rules\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

class UpdateContactInformationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // An unchanged legacy number that does not meet the rule still passes.
        $current = ContactInformation::query()->first();

        return [
            'phone' => ['nullable', 'string', new PhoneNumber($current?->getRawOriginal('phone'))],
            'whatsapp' => ['nullable', 'string', new PhoneNumber($current?->getRawOriginal('whatsapp'))],
            'email' => 'nullable|email|max:'.config('mr_ashraf.validation.contact_email_max'),
            'location' => 'nullable|string|max:'.config('mr_ashraf.validation.contact_location_max'),
        ];
    }
}
