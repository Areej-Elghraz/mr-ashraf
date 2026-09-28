<?php

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$request = Request::create('/api/v1/admin/categories/1', 'DELETE', ['confirm' => true]);
// mock authentication
$user = User::first();
$app->make('auth')->login($user);
$response = $kernel->handle($request);
echo $response->getContent();
