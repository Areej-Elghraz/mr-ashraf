<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class TrashedCountsController extends Controller
{
    use ApiResponseTrait;

    public function index(): JsonResponse
    {
        return $this->successResponse([
            'products' => Product::onlyTrashed()->count(),
            'suppliers' => Supplier::onlyTrashed()->count(),
            'categories' => Category::onlyTrashed()->count(),
        ], 'تم جلب إحصائيات المحذوفات بنجاح.');
    }
}
