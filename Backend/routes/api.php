<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\AIController;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware('auth:api')->group(function () {
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware('auth:api')->group(function () {
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('products', ProductController::class);

    Route::apiResource('sales', SaleController::class)
    ->only(['index', 'store', 'show']);

    Route::apiResource('expenses', ExpenseController::class);

    Route::prefix('inventory')->controller(InventoryController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/summary', 'summary');
        Route::get('/low-stock', 'lowStock');
        Route::get('/out-of-stock', 'outOfStock');
    });

    Route::get('/dashboard', [DashboardController::class, 'index']);

    Route::post('/ai/chat', [AIController::class, 'chat']);
});
