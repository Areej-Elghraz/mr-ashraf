<?php

use App\Http\Controllers\Public\ProductController;
use App\Http\Requests\Product\ProductGetRequest;
use App\Models\Product;
use Illuminate\Contracts\Console\Kernel;

require 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

try {
    $req = ProductGetRequest::createFromBase(request());
    $id = Product::publiclyEligible()->first()->id ?? 1;
    $res = app(ProductController::class)->show($req, $id);
    echo "OK\n";
} catch (Throwable $e) {
    echo get_class($e).': '.$e->getMessage()."\n".$e->getTraceAsString();
}
