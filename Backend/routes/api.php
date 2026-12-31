<?php

use App\Http\Controllers\Api\AIController;
use App\Http\Controllers\Api\AIReportController;
use App\Http\Controllers\Api\ApprovalRequestController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BusinessRecommendationController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\PlatformAdminController;
use App\Http\Controllers\Api\PlatformBusinessAccountController;
use App\Http\Controllers\Api\PlatformMonitoringController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:3,1');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    Route::middleware(['auth:api', 'active'])->group(function () {
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::delete('/profile/photo', [AuthController::class, 'removeProfilePhoto']);

        Route::put('/password', [AuthController::class, 'changePassword'])
            ->middleware('role:'.User::ROLE_PLATFORM_ADMIN.','.User::ROLE_BUSINESS_OWNER);

        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware(['auth:api', 'throttle:business', 'role:'.User::ROLE_BUSINESS_OWNER])->group(function () {
    Route::get('/approval-requests', [ApprovalRequestController::class, 'index']);
    Route::post('/approval-requests', [ApprovalRequestController::class, 'store']);
    Route::get('/approval-requests/{approvalRequest}', [ApprovalRequestController::class, 'show'])
        ->whereNumber('approvalRequest');
    Route::post('/approval-requests/{approvalRequest}/approve', [ApprovalRequestController::class, 'approve'])
        ->whereNumber('approvalRequest');
    Route::post('/approval-requests/{approvalRequest}/reject', [ApprovalRequestController::class, 'reject'])
        ->whereNumber('approvalRequest');

    Route::get('/recommendations', [BusinessRecommendationController::class, 'index']);
    Route::post('/recommendations/generate', [BusinessRecommendationController::class, 'generate']);
    Route::get('/recommendations/{recommendation}', [BusinessRecommendationController::class, 'show'])
        ->whereNumber('recommendation');
    Route::patch('/recommendations/{recommendation}/review', [BusinessRecommendationController::class, 'review'])
        ->whereNumber('recommendation');
    Route::patch('/recommendations/{recommendation}/dismiss', [BusinessRecommendationController::class, 'dismiss'])
        ->whereNumber('recommendation');

    Route::apiResource('categories', CategoryController::class);

    Route::get('/products/next-sku', [ProductController::class, 'nextSku']);
    Route::apiResource('products', ProductController::class);

    Route::apiResource('sales', SaleController::class)
        ->only(['index', 'store', 'show']);

    Route::apiResource('expenses', ExpenseController::class);

    Route::prefix('inventory')
        ->controller(InventoryController::class)
        ->group(function () {
            Route::get('/', 'index');
            Route::get('/summary', 'summary');
            Route::get('/low-stock', 'lowStock');
            Route::get('/out-of-stock', 'outOfStock');
        });

    Route::get('/dashboard', [DashboardController::class, 'index']);
});

Route::middleware(['auth:api', 'role:'.User::ROLE_BUSINESS_OWNER])
    ->prefix('ai')
    ->controller(AIController::class)
    ->group(function () {
        Route::get('/conversations/search', 'searchConversations')
            ->middleware('throttle:business');
        Route::get('/conversations', 'conversations')
            ->middleware('throttle:business');
        Route::patch('/conversations/{conversation}/pin', 'setConversationPinned')
            ->whereNumber('conversation')
            ->middleware('throttle:business');
        Route::patch('/conversations/{conversation}', 'renameConversation')
            ->whereNumber('conversation')
            ->middleware('throttle:business');
        Route::delete('/conversations/{conversation}', 'deleteConversation')
            ->whereNumber('conversation')
            ->middleware('throttle:business');
        Route::get('/conversations/{conversation}', 'showConversation')
            ->whereNumber('conversation')
            ->middleware('throttle:business');
        Route::post('/conversations/{conversation}/messages/{message}/edit', 'editMessage')
            ->whereNumber('conversation')
            ->whereNumber('message')
            ->middleware('throttle:business');
        Route::get('/conversations/{conversation}/messages/{message}/export/{format}', [AIReportController::class, 'export'])
            ->whereNumber('conversation')
            ->whereNumber('message')
            ->middleware('throttle:business');
        Route::post('/chat', 'chat')
            ->middleware('throttle:10,1');
    });

Route::middleware([
    'auth:api',
    'throttle:business',
    'role:'.User::ROLE_PLATFORM_OWNER.','.User::ROLE_PLATFORM_ADMIN,
])
    ->prefix('platform')
    ->group(function () {
        Route::get('/monitoring/statistics', [
            PlatformMonitoringController::class,
            'statistics',
        ]);

        Route::get('/business-accounts', [
            PlatformBusinessAccountController::class,
            'index',
        ]);

        Route::get('/business-accounts/{id}', [
            PlatformBusinessAccountController::class,
            'show',
        ])->whereNumber('id');
    });

Route::middleware([
    'auth:api',
    'throttle:business',
    'role:'.User::ROLE_PLATFORM_OWNER,
])
    ->prefix('platform/business-accounts')
    ->controller(PlatformBusinessAccountController::class)
    ->group(function () {
        Route::patch('/{id}/status', 'updateStatus')
            ->whereNumber('id');
    });

Route::middleware(['auth:api', 'throttle:business', 'role:'.User::ROLE_PLATFORM_OWNER])
    ->prefix('platform/admins')
    ->controller(PlatformAdminController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('/{id}', 'show')->whereNumber('id');
        Route::put('/{id}', 'update')->whereNumber('id');
        Route::patch('/{id}/status', 'updateStatus')->whereNumber('id');
        Route::delete('/{id}', 'destroy')->whereNumber('id');
    });
