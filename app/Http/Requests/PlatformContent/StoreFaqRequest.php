<?php

namespace App\Http\Requests\PlatformContent;

use Illuminate\Foundation\Http\FormRequest;

class StoreFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'question' => 'required|string|max:'.config('mr_ashraf.validation.faq_question_max'),
            'answer' => 'required|string|max:'.config('mr_ashraf.validation.faq_answer_max'),
            'is_visible' => 'boolean',
        ];
    }
}
