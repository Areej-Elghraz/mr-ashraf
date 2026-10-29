<?php

namespace App\Http\Requests\Auth;

use App\Services\OtpService;
use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:255'],
            'otp' => ['required', 'string', 'size:'.OtpService::OTP_LENGTH],
        ];
    }

    /**
     * A submitted code never reveals its expected format.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'otp.size' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
            'otp.string' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
        ];
    }
}
