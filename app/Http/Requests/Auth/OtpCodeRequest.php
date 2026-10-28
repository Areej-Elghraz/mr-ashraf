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
}
