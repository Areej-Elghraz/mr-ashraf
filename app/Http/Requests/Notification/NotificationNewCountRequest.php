<?php

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;

class NotificationNewCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // The app's stored marker (a previous `latest_id`); absent on a fresh installation.
            'after_id' => 'nullable|integer|min:0',
        ];
    }

    public function afterId(): ?int
    {
        $afterId = $this->validated('after_id');

        return $afterId === null ? null : (int) $afterId;
    }
}
