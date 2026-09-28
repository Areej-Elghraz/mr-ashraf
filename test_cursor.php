<?php

use App\Models\Category;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
dump(Category::select('categories.*')->selectSub(Product::selectRaw('COUNT(*)')->whereColumn('products.category_id', 'categories.id')->whereNull('products.deleted_at'), 'effective_products_count')->orderByDesc('effective_products_count')->orderByDesc('id')->cursorPaginate(2)->nextCursor()?->encode());
