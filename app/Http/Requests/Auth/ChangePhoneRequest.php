<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangePhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'new_phone' => ['required', 'string', 'max:20', Rule::unique('users', 'phone')->ignore($this->user()->id), 'confirmed'],
        ];
    }
}
