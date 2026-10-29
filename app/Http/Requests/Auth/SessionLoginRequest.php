<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class SessionLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:6', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Existing credential: no length/format rule is revealed (the rules still apply).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.min' => 'بيانات تسجيل الدخول غير صحيحة.',
            'password.max' => 'بيانات تسجيل الدخول غير صحيحة.',
            'password.string' => 'بيانات تسجيل الدخول غير صحيحة.',
        ];
    }
}
