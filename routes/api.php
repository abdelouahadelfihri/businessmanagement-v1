<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ---------------------
// Sanctum default user route
// ---------------------
Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// ---------------------
// Purchases Controllers
// ---------------------
use App\Http\Controllers\MasterData\SupplierController;
use App\Http\Controllers\MasterData\CustomerController;
use App\Http\Controllers\Purchases\PurchaseOrderController;
use App\Http\Controllers\Purchases\PurchaseReceiptController;
use App\Http\Controllers\Purchases\PurchaseInvoiceController;
use App\Http\Controllers\Purchases\PurchaseRequestController;

// Purchases Routes
Route::apiResource('suppliers', SupplierController::class);
Route::apiResource('customers', CustomerController::class);
Route::apiResource('purchase-orders', PurchaseOrderController::class);
Route::apiResource('purchase-receipts', PurchaseReceiptController::class);
Route::apiResource('purchase-invoices', PurchaseInvoiceController::class);
Route::apiResource('purchase-requests', PurchaseRequestController::class);

// ---------------------
// MasterData Controllers
// ---------------------
use App\Http\Controllers\MasterData\CategoryController;
use App\Http\Controllers\MasterData\ProductController;
use App\Http\Controllers\MasterData\LocationController;
use App\Http\Controllers\MasterData\TransferController;
use App\Http\Controllers\MasterData\WarehouseController;

// MasterData Routes

Route::apiResource('categories', CategoryController::class);
Route::apiResource('products', ProductController::class);
Route::apiResource('locations', LocationController::class);
Route::apiResource('transfers', TransferController::class);
Route::apiResource('warehouses', WarehouseController::class);