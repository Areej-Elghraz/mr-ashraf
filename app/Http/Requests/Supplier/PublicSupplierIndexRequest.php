<?php

namespace App\Http\Requests\Supplier;

use Closure;
use Illuminate\Pagination\Cursor;

/**
 * Public Supplier index: the shared index rules plus the optional `verified` filter and a
 * cursor check for the public ordering (Supplier::scopeApplyIndexSort).
 */
class PublicSupplierIndexRequest extends SupplierIndexRequest
{
    /**
     * Columns of the public ordering; a cursor must carry all of them.
     */
    private const CURSOR_PARAMETERS = ['products_count', 'created_at', 'id'];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'verified' => 'nullable|boolean',
            'cursor' => ['nullable', 'string', $this->cursorMatchesOrdering(...)],
        ];
    }

    public function messages(): array
    {
        return [
            'cursor.string' => 'مؤشر الصفحة غير صالح، ابدأ من الصفحة الأولى.',
        ];
    }

    /**
     * verified=1 => verified Suppliers only; verified=0 or omitted => no filter.
     */
    public function wantsVerifiedOnly(): bool
    {
        return $this->boolean('verified');
    }

    /**
     * A decodable cursor from another ordering (e.g. the former verified-first order) would
     * make the paginator throw; reject it so the client restarts from the first page.
     * An undecodable cursor keeps the paginator's default behavior (first page).
     */
    private function cursorMatchesOrdering(string $attribute, mixed $value, Closure $fail): void
    {
        $cursor = Cursor::fromEncoded($value);

        if ($cursor === null) {
            return;
        }

        $parameters = $cursor->toArray();

        foreach (self::CURSOR_PARAMETERS as $name) {
            if (! array_key_exists($name, $parameters) || ! is_scalar($parameters[$name])) {
                $fail('مؤشر الصفحة لم يعد صالحًا بعد تغيير ترتيب الموردين، ابدأ من الصفحة الأولى.');

                return;
            }
        }
    }
}
