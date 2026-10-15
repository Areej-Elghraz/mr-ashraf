<?php

namespace App\Http\Requests\Notification;

use App\Support\LimitPolicy;
use Illuminate\Foundation\Http\FormRequest;

class NotificationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'limit' => LimitPolicy::collectionLimitRules(),
            'paginate' => 'nullable|boolean',
        ];
    }
}
