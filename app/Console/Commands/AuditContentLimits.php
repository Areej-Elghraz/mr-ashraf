<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Rules\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only report of stored values that exceed the configured content limits (they predate
 * the limits and stay editable through MaxLengthUnlessUnchanged). Never writes anything.
 * Soft-deleted records are included (they can be restored) and marked as trashed.
 */
class AuditContentLimits extends Command
{
    protected $signature = 'content:audit-limits';

    protected $description = 'List existing Product specification values, Product names and descriptions, Supplier names, Category names, FAQ answers and About bios longer than the configured limits, and phone / WhatsApp values breaking the phone rule (read-only).';

    public function handle(): int
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $this->error('Cannot connect to the database (connection: '.DB::getDefaultConnection().'). Start the database server and run the command again. Nothing was read or changed.');

            return self::FAILURE;
        }

        $specificationMax = (int) config('mr_ashraf.content_limits.product_specification_value');
        $categoryNameMax = (int) config('mr_ashraf.content_limits.category_name');
        $productNameMax = (int) config('mr_ashraf.content_limits.product_name');
        $productDescriptionMax = (int) config('mr_ashraf.content_limits.product_description');
        $supplierNameMax = (int) config('mr_ashraf.content_limits.supplier_name');

        $specificationRows = [];
        $productNameRows = [];
        $productDescriptionRows = [];

        Product::withTrashed()
            ->select(['id', 'name', 'description', 'deleted_at', ...Product::SPECIFICATION_FIELDS])
            ->lazyById(500)
            ->each(function (Product $product) use ($specificationMax, $productNameMax, $productDescriptionMax, &$specificationRows, &$productNameRows, &$productDescriptionRows) {
                $trashed = $product->deleted_at ? 'yes' : 'no';

                foreach (Product::SPECIFICATION_FIELDS as $field) {
                    $value = $product->getRawOriginal($field);
                    $length = is_string($value) ? mb_strlen($value) : 0;

                    if ($length > $specificationMax) {
                        $specificationRows[] = [$product->id, $product->name, $field, $length, $trashed];
                    }
                }

                $nameLength = mb_strlen((string) $product->getRawOriginal('name'));

                if ($nameLength > $productNameMax) {
                    $productNameRows[] = [$product->id, $product->name, $nameLength, $trashed];
                }

                // The description itself is not printed (it can be long); the name identifies it.
                $descriptionLength = mb_strlen((string) $product->getRawOriginal('description'));

                if ($descriptionLength > $productDescriptionMax) {
                    $productDescriptionRows[] = [$product->id, $product->name, $descriptionLength, $trashed];
                }
            });

        $supplierNameRows = [];

        Supplier::withTrashed()
            ->select(['id', 'name', 'deleted_at'])
            ->lazyById(500)
            ->each(function (Supplier $supplier) use ($supplierNameMax, &$supplierNameRows) {
                $length = mb_strlen((string) $supplier->getRawOriginal('name'));

                if ($length > $supplierNameMax) {
                    $supplierNameRows[] = [$supplier->id, $supplier->name, $length, $supplier->deleted_at ? 'yes' : 'no'];
                }
            });

        $categoryRows = [];

        Category::withTrashed()
            ->select(['id', 'name', 'parent_id', 'deleted_at'])
            ->lazyById(500)
            ->each(function (Category $category) use ($categoryNameMax, &$categoryRows) {
                $length = mb_strlen((string) $category->getRawOriginal('name'));

                if ($length > $categoryNameMax) {
                    $categoryRows[] = [
                        $category->id,
                        $category->parent_id === null ? 'parent' : 'child',
                        $category->parent_id ?? '-',
                        $category->name,
                        $length,
                        $category->deleted_at ? 'yes' : 'no',
                    ];
                }
            });

        $this->info("Product specification values longer than {$specificationMax} characters: ".count($specificationRows));

        if ($specificationRows !== []) {
            $this->table(['product_id', 'product_name', 'field', 'length', 'trashed'], $specificationRows);
        }

        $this->info("Category names longer than {$categoryNameMax} characters: ".count($categoryRows));

        if ($categoryRows !== []) {
            $this->table(['category_id', 'type', 'parent_id', 'name', 'length', 'trashed'], $categoryRows);
        }

        $this->info("Product names longer than {$productNameMax} characters: ".count($productNameRows));

        if ($productNameRows !== []) {
            $this->table(['product_id', 'product_name', 'length', 'trashed'], $productNameRows);
        }

        $this->info("Product descriptions longer than {$productDescriptionMax} characters: ".count($productDescriptionRows));

        if ($productDescriptionRows !== []) {
            $this->table(['product_id', 'product_name', 'length', 'trashed'], $productDescriptionRows);
        }

        $this->info("Supplier names longer than {$supplierNameMax} characters: ".count($supplierNameRows));

        if ($supplierNameRows !== []) {
            $this->table(['supplier_id', 'name', 'length', 'trashed'], $supplierNameRows);
        }

        // FAQ answers and About bios (config mr_ashraf.validation, the same limits as the Form
        // Requests). The text itself is not printed (it can be long).
        $faqAnswerMax = (int) config('mr_ashraf.validation.faq_answer_max');
        $faqRows = [];
        DB::table('faqs')->orderBy('id')->select(['id', 'question', 'answer', 'is_visible'])
            ->each(function ($faq) use ($faqAnswerMax, &$faqRows) {
                $length = mb_strlen((string) $faq->answer);
                if ($length > $faqAnswerMax) {
                    $faqRows[] = [$faq->id, $faq->question, $length, $faq->is_visible ? 'yes' : 'no'];
                }
            });

        $this->info("FAQ answers longer than {$faqAnswerMax} characters: ".count($faqRows));

        if ($faqRows !== []) {
            $this->table(['faq_id', 'question', 'length', 'visible'], $faqRows);
        }

        $aboutBioMax = (int) config('mr_ashraf.validation.about_bio_max');
        $aboutRows = [];
        DB::table('abouts')->orderBy('id')->select(['id', 'bio'])
            ->each(function ($about) use ($aboutBioMax, &$aboutRows) {
                $length = mb_strlen((string) $about->bio);
                if ($length > $aboutBioMax) {
                    $aboutRows[] = [$about->id, $length];
                }
            });

        $this->info("About bios longer than {$aboutBioMax} characters: ".count($aboutRows));

        if ($aboutRows !== []) {
            $this->table(['about_id', 'length'], $aboutRows);
        }

        $phoneRows = $this->phoneRows();
        $this->info('Phone / WhatsApp values not matching the phone rule (ASCII digits, optional leading +, at most '.PhoneNumber::maxLength().' characters): '.count($phoneRows));

        if ($phoneRows !== []) {
            $this->table(['source', 'record_id', 'field', 'value', 'length', 'problem', 'trashed'], $phoneRows);
        }

        $this->line('Read-only report: no record was changed.');

        return self::SUCCESS;
    }

    /**
     * Stored Admin, Supplier (soft-deleted included) and platform contact numbers that break
     * App\Rules\PhoneNumber.
     *
     * @return list<array<int, mixed>>
     */
    private function phoneRows(): array
    {
        $rows = [];
        $check = function (string $source, int $id, string $field, ?string $value, string $trashed) use (&$rows) {
            if ($value === null || PhoneNumber::isValid($value)) {
                return;
            }

            $problems = [];
            if (preg_match(PhoneNumber::PATTERN, $value) !== 1) {
                $problems[] = 'format';
            }
            if (mb_strlen($value) > PhoneNumber::maxLength()) {
                $problems[] = 'length';
            }

            $rows[] = [$source, $id, $field, $value, mb_strlen($value), implode(', ', $problems), $trashed];
        };

        DB::table('users')->orderBy('id')->select(['id', 'phone'])
            ->each(fn ($user) => $check('users', $user->id, 'phone', $user->phone, '-'));

        DB::table('supplier_contacts')
            ->join('suppliers', 'suppliers.id', '=', 'supplier_contacts.supplier_id')
            ->whereIn('supplier_contacts.type', ['phone', 'whatsapp'])
            ->orderBy('supplier_contacts.supplier_id')->orderBy('supplier_contacts.type')
            ->select(['supplier_contacts.id', 'supplier_contacts.supplier_id', 'supplier_contacts.type', 'supplier_contacts.value', 'suppliers.deleted_at'])
            ->each(fn ($contact) => $check('suppliers', $contact->supplier_id, $contact->type, $contact->value, $contact->deleted_at ? 'yes' : 'no'));

        DB::table('contact_information')->orderBy('id')->select(['id', 'phone', 'whatsapp'])
            ->each(function ($contact) use ($check) {
                $check('contact_information', $contact->id, 'phone', $contact->phone, '-');
                $check('contact_information', $contact->id, 'whatsapp', $contact->whatsapp, '-');
            });

        return $rows;
    }
}
