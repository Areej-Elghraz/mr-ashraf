<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\CategoryService;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    $c = Category::factory()->create();
    $s = Supplier::factory()->create();
    $p = Product::factory()->create(['category_id' => $c->id, 'supplier_id' => $s->id]);
    app(CategoryService::class)->softDeleteCategory($c);
    echo "Success\n";
} catch (Exception $e) {
    echo get_class($e).' => '.$e->getMessage()."\n".$e->getTraceAsString();
}
