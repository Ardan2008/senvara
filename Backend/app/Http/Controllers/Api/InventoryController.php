<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;

class InventoryController extends Controller
{
    /**
     * Display inventory list with search and filters.
     */
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string|max:150',
            'status' => 'nullable|in:in_stock,low_stock,out_of_stock',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = JWTAuth::parseToken()->authenticate();

        $query = $user->products()
            ->where('is_active', true)
            ->with('category:id,name');

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            match ($request->status) {
                'out_of_stock' => $query->where('stock', 0),

                'low_stock' => $query
                    ->where('stock', '>', 0)
                    ->whereColumn('stock', '<=', 'minimum_stock'),

                'in_stock' => $query
                    ->whereColumn('stock', '>', 'minimum_stock'),
            };
        }

        $inventory = $query
            ->orderBy('stock')
            ->paginate($request->integer('per_page', 15));

        $inventory->getCollection()->transform(function ($product) {
            $product->inventory_status = match (true) {
                $product->stock === 0 => 'out_of_stock',
                $product->stock <= $product->minimum_stock => 'low_stock',
                default => 'in_stock',
            };

            return $product;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Inventory retrieved successfully.',
            'data' => $inventory,
        ]);
    }

    /**
     * Display inventory summary.
     */
    public function summary(): JsonResponse
    {
        /** @var User $user */
        $user = JWTAuth::parseToken()->authenticate();

        $products = $user->products()
            ->where('is_active', true);

        $totalProducts = (clone $products)->count();

        $outOfStock = (clone $products)
            ->where('stock', 0)
            ->count();

        $lowStock = (clone $products)
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->count();

        $inStock = (clone $products)
            ->whereColumn('stock', '>', 'minimum_stock')
            ->count();

        $totalStock = (clone $products)->sum('stock');

        return response()->json([
            'status' => 'success',
            'message' => 'Inventory summary retrieved successfully.',
            'data' => [
                'total_products' => $totalProducts,
                'total_stock' => $totalStock,
                'in_stock' => $inStock,
                'low_stock' => $lowStock,
                'out_of_stock' => $outOfStock,
            ],
        ]);
    }

    /**
     * Display low stock products.
     */
    public function lowStock(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = JWTAuth::parseToken()->authenticate();

        $products = $user->products()
            ->with('category:id,name')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->orderBy('stock')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'message' => 'Low stock products retrieved successfully.',
            'data' => $products,
        ]);
    }

    /**
     * Display out of stock products.
     */
    public function outOfStock(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = JWTAuth::parseToken()->authenticate();

        $products = $user->products()
            ->with('category:id,name')
            ->where('is_active', true)
            ->where('stock', 0)
            ->orderBy('name')
            ->paginate($request->integer('per_page', 15));

        return response()->json([
            'status' => 'success',
            'message' => 'Out of stock products retrieved successfully.',
            'data' => $products,
        ]);
    }
}
