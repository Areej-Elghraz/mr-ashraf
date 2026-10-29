<?php

namespace App\Http\Requests\Auth;

use App\Services\OtpService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The 6-digit Email OTP of an Admin login step.
 */
class OtpCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['code' => ['required', 'string', 'regex:/^\d{'.OtpService::OTP_LENGTH.'}$/']];
    }

    /**
     * A submitted code never reveals its expected format.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'رمز التحقق مطلوب.',
            'code.regex' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
            'code.string' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
        ];
    }
}
