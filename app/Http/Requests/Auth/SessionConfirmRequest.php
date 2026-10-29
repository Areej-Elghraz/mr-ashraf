<?php

namespace App\Http\Requests\Auth;

use App\Services\OtpService;
use Illuminate\Foundation\Http\FormRequest;

class SessionConfirmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'regex:/^\d{'.OtpService::OTP_LENGTH.'}$/'],
        ];
    }

    /**
     * Existing credentials: neither the password nor the code reveals its expected length or format.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.max' => 'بيانات التحقق غير صحيحة.',
            'password.string' => 'بيانات التحقق غير صحيحة.',
            'code.required' => 'رمز التحقق مطلوب.',
            'code.regex' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
            'code.string' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
        ];
    }
}
