<?php

namespace App\Http\Requests\Auth;

use App\Services\OtpService;
use Illuminate\Foundation\Http\FormRequest;

class BearerOtpVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'otp_token' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'regex:/^\d{'.OtpService::OTP_LENGTH.'}$/'],
        ];
    }
}
