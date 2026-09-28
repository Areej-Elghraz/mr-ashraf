<?php

use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$timeObj = now();
$query = Product::query()
    ->where('is_visible', true) // simulate publiclyEligible called BEFORE fromSub
    ->fromSub(function ($q) use ($timeObj) {
        $q->from('products')
            ->selectRaw('products.*, (CASE WHEN products.featured_from <= ? AND products.featured_until >= ? AND products.featured_cancelled_at IS NULL THEN 1 ELSE 0 END) as current_featured_sort', [$timeObj, $timeObj]);
    }, 'products')
    ->orderByDesc('current_featured_sort')
    ->orderByDesc('created_at')
    ->orderByDesc('id')
    ->with(['supplier', 'category']);

$page1 = $query->cursorPaginate(2);
echo 'Page 1 count: '.$page1->count()."\n";
