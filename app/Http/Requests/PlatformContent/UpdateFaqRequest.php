<?php

namespace App\Http\Requests\PlatformContent;

use App\Models\Faq;
use App\Rules\MaxLengthUnlessUnchanged;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'question' => 'sometimes|string|max:'.config('mr_ashraf.validation.faq_question_max'),
            // An unchanged legacy answer longer than the limit stays editable.
            'answer' => ['sometimes', 'string', new MaxLengthUnlessUnchanged((int) config('mr_ashraf.validation.faq_answer_max'), $this->storedAnswer())],
            'is_visible' => 'boolean',
        ];
    }

    private function storedAnswer(): ?string
    {
        $faq = $this->route('faq');

        return $faq instanceof Faq ? $faq->getRawOriginal('answer') : null;
    }
}
