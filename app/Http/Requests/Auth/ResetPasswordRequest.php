<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:'.config('mr_ashraf.validation.password_min'), 'confirmed'],
        ];
    }
}
