<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Tymon\JWTAuth\Facades\JWTAuth;

class SaleController extends Controller
{
    /**
     * Menampilkan daftar transaksi milik Owner.
     */
    public function index(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $filters = $validator->validated();

        $sales = $user->sales()
            ->withCount('items')
            ->when(
                !empty($filters['search']),
                fn ($query) => $query->where(
                    'invoice_number',
                    'like',
                    '%' . $filters['search'] . '%'
                )
            )
            ->latest('sold_at')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'status' => 'success',
            'message' => 'Sales retrieved successfully.',
            'data' => $sales,
        ]);
    }

    /**
     * Membuat transaksi dan mengurangi stok secara atomik.
     */
    public function store(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],
            'discount' => [
                'sometimes',
                'numeric',
                'min:0',
            ],
            'sold_at' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'payment_method' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
            ],
            'notes' => [
                'sometimes',
                'nullable',
                'string',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();

        try {
            $sale = DB::transaction(function () use ($user, $data) {

                $items = collect($data['items']);

                $productIds = $items
                    ->pluck('product_id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values();

                // Kunci baris produk untuk mencegah
                // dua transaksi mengurangi stok bersamaan.
                $products = Product::query()
                    ->where('user_id', $user->id)
                    ->whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $productIds->count()) {
                    throw ValidationException::withMessages([
                        'items' => [
                            'One or more products were not found.',
                        ],
                    ]);
                }

                $subtotalCents = 0;
                $totalCostCents = 0;
                $preparedItems = [];

                foreach ($items as $item) {
                    $product = $products->get(
                        (int) $item['product_id']
                    );

                    $quantity = (int) $item['quantity'];

                    if (!$product->is_active) {
                        throw ValidationException::withMessages([
                            'items' => [
                                "Product {$product->name} is inactive.",
                            ],
                        ]);
                    }

                    if ($product->stock < $quantity) {
                        throw ValidationException::withMessages([
                            'items' => [
                                "Insufficient stock for {$product->name}. "
                                . "Available stock: {$product->stock}.",
                            ],
                        ]);
                    }

                    $sellingPriceCents = (int) round(
                        (float) $product->selling_price * 100
                    );

                    $costPriceCents = (int) round(
                        (float) $product->cost_price * 100
                    );

                    $itemSubtotal = $sellingPriceCents * $quantity;
                    $itemCost = $costPriceCents * $quantity;

                    $subtotalCents += $itemSubtotal;
                    $totalCostCents += $itemCost;

                    $preparedItems[] = [
                        'product' => $product,
                        'quantity' => $quantity,
                        'selling_price' => $sellingPriceCents,
                        'cost_price' => $costPriceCents,
                        'subtotal' => $itemSubtotal,
                        'total_cost' => $itemCost,
                    ];
                }

                $discountCents = (int) round(
                    (float) ($data['discount'] ?? 0) * 100
                );

                if ($discountCents > $subtotalCents) {
                    throw ValidationException::withMessages([
                        'discount' => [
                            'Discount cannot exceed the subtotal.',
                        ],
                    ]);
                }

                $totalCents = $subtotalCents - $discountCents;
                $grossProfitCents = $totalCents - $totalCostCents;

                $money = fn (int $cents) => number_format(
                    $cents / 100,
                    2,
                    '.',
                    ''
                );

                $sale = $user->sales()->create([
                    'invoice_number' => 'SV-'
                        . now()->format('YmdHis')
                        . '-'
                        . strtoupper(Str::random(6)),

                    'sold_at' => $data['sold_at'] ?? now(),

                    'subtotal' => $money($subtotalCents),
                    'discount' => $money($discountCents),
                    'total' => $money($totalCents),
                    'total_cost' => $money($totalCostCents),
                    'gross_profit' => $money($grossProfitCents),

                    'payment_method' => $data['payment_method'] ?? null,
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($preparedItems as $prepared) {
                    $product = $prepared['product'];
                    $quantity = $prepared['quantity'];

                    // Snapshot informasi produk saat transaksi.
                    $sale->items()->create([
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'sku' => $product->sku,

                        'cost_price' => $money(
                            $prepared['cost_price']
                        ),

                        'selling_price' => $money(
                            $prepared['selling_price']
                        ),

                        'quantity' => $quantity,

                        'subtotal' => $money(
                            $prepared['subtotal']
                        ),

                        'total_cost' => $money(
                            $prepared['total_cost']
                        ),

                        'gross_profit' => $money(
                            $prepared['subtotal']
                            - $prepared['total_cost']
                        ),
                    ]);

                    // Pengurangan stok dalam transaksi database yang sama.
                    $product->decrement('stock', $quantity);
                }

                return $sale;
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Sale created successfully.',
                'data' => $sale->load('items'),
            ], 201);

        } catch (ValidationException $exception) {
            throw $exception;
        }
    }

    /**
     * Menampilkan detail transaksi milik Owner.
     */
    public function show(int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $sale = $user->sales()
            ->with('items')
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Sale retrieved successfully.',
            'data' => $sale,
        ]);
    }
}
