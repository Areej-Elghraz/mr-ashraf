<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Console\Command;

/**
 * Read-only report of stored values that exceed the configured content limits (they predate
 * the limits and stay editable through MaxLengthUnlessUnchanged). Never writes anything.
 * Soft-deleted records are included (they can be restored) and marked as trashed.
 */
class AuditContentLimits extends Command
{
    protected $signature = 'content:audit-limits';

    protected $description = 'List existing Product specification values, Product names and descriptions, Supplier names and Category names longer than the configured limits (read-only).';

    public function handle(): int
    {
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

        $this->line('Read-only report: no record was changed.');

        return self::SUCCESS;
    }
}
