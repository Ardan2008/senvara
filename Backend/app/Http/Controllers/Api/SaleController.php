<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Money;
use Brick\Math\BigInteger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
                ! empty($filters['search']),
                fn ($query) => $query->where(
                    'invoice_number',
                    'like',
                    '%'.$filters['search'].'%'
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
            'items' => ['required', 'array', 'min:1', 'max:100'],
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
                'max:10000',
            ],
            'discount' => [
                'sometimes',
                'numeric',
                'min:0',
                'max:9999999999999.99',
                'decimal:0,2',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (
                        is_float($value)
                        && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)
                    ) {
                        $fail('Large discount values must be provided as a string to preserve precision.');
                    }
                },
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
                'max:1000',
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

        $sale = DB::transaction(function () use ($user, $data) {
            $items = collect($data['items']);

            $productIds = $items
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values();

            // Kunci baris produk untuk mencegah transaksi
            // bersamaan mengurangi stok yang sama.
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

            // Semua nominal dihitung dalam satuan sen.
            // BigInteger mencegah overflow integer PHP.
            $subtotalCents = BigInteger::of('0');
            $totalCostCents = BigInteger::of('0');
            $preparedItems = [];

            foreach ($items as $item) {
                $product = $products->get(
                    (int) $item['product_id']
                );

                $quantity = (int) $item['quantity'];

                if (! $product->is_active) {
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
                            ."Available stock: {$product->stock}.",
                        ],
                    ]);
                }

                // Konversi harga ke sen tanpa floating point.
                $sellingPriceCents = Money::toCents(
                    (string) $product->selling_price
                );

                $costPriceCents = Money::toCents(
                    (string) $product->cost_price
                );

                // Hitung subtotal dan HPP item.
                $itemSubtotal = $sellingPriceCents->multipliedBy(
                    $quantity
                );

                $itemCost = $costPriceCents->multipliedBy(
                    $quantity
                );

                // Pastikan nominal setiap item tidak melebihi
                // batas DECIMAL(15,2).
                if (
                    Money::exceedsMaximum($itemSubtotal)
                    || Money::exceedsMaximum($itemCost)
                ) {
                    throw ValidationException::withMessages([
                        'items' => [
                            'An item amount exceeds the supported maximum.',
                        ],
                    ]);
                }

                $subtotalCents = $subtotalCents->plus(
                    $itemSubtotal
                );

                $totalCostCents = $totalCostCents->plus(
                    $itemCost
                );

                // Pastikan akumulasi transaksi tetap aman.
                if (
                    Money::exceedsMaximum($subtotalCents)
                    || Money::exceedsMaximum($totalCostCents)
                ) {
                    throw ValidationException::withMessages([
                        'items' => [
                            'The transaction amount exceeds the supported maximum.',
                        ],
                    ]);
                }

                $preparedItems[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'selling_price' => $sellingPriceCents,
                    'cost_price' => $costPriceCents,
                    'subtotal' => $itemSubtotal,
                    'total_cost' => $itemCost,
                ];
            }

            // Konversi diskon ke sen.
            $discountInput = $data['discount'] ?? '0';

            if (is_float($discountInput) && abs($discountInput) >= Money::MAX_SAFE_FLOAT) {
                throw ValidationException::withMessages([
                    'discount' => [
                        'Large discount values must be provided as a string to preserve precision.',
                    ],
                ]);
            }

            $discountCents = Money::toCents($discountInput);

            if (Money::exceedsMaximum($discountCents)) {
                throw ValidationException::withMessages([
                    'discount' => [
                        'Discount exceeds the supported maximum.',
                    ],
                ]);
            }

            if ($discountCents->compareTo($subtotalCents) > 0) {
                throw ValidationException::withMessages([
                    'discount' => [
                        'Discount cannot exceed the subtotal.',
                    ],
                ]);
            }

            $totalCents = $subtotalCents->minus(
                $discountCents
            );

            // Alokasi diskon proporsional menggunakan
            // pembagian presisi penuh.
            $discountAllocations = [];
            $allocatedDiscountCents = BigInteger::of('0');

            foreach ($preparedItems as $index => $prepared) {
                if ($subtotalCents->compareTo(0) > 0) {
                    $numerator = $discountCents->multipliedBy(
                        $prepared['subtotal']
                    );

                    $baseShare = $numerator->quotient(
                        $subtotalCents
                    );

                    $remainder = $numerator->remainder(
                        $subtotalCents
                    );
                } else {
                    // Jika subtotal nol, diskon juga pasti nol.
                    $baseShare = BigInteger::of('0');
                    $remainder = BigInteger::of('0');
                }

                $discountAllocations[] = [
                    'index' => $index,
                    'discount' => $baseShare,
                    'remainder' => $remainder,
                ];

                $allocatedDiscountCents =
                    $allocatedDiscountCents->plus($baseShare);
            }

            // Sisa pembulatan diberikan kepada item
            // dengan pecahan terbesar.
            usort($discountAllocations, function ($a, $b) {
                $comparison = $b['remainder']->compareTo(
                    $a['remainder']
                );

                return $comparison !== 0
                    ? $comparison
                    : $a['index'] <=> $b['index'];
            });

            $remainingDiscountCents = $discountCents->minus(
                $allocatedDiscountCents
            );

            // Sisa selalu lebih kecil daripada jumlah item.
            $remaining = (int) $remainingDiscountCents->toBase(10);

            for ($i = 0; $i < $remaining; $i++) {
                $discountAllocations[$i]['discount'] =
                    $discountAllocations[$i]['discount']->plus(1);
            }

            // Masukkan hasil alokasi ke data item.
            foreach ($discountAllocations as $allocation) {
                $preparedItems[$allocation['index']]['discount'] =
                    $allocation['discount'];
            }

            // Total laba transaksi setelah diskon.
            $grossProfitCents = $totalCents->minus(
                $totalCostCents
            );

            // Formatter nominal untuk penyimpanan DECIMAL(15,2).
            $money = fn (BigInteger $cents) => Money::fromCents($cents);

            // Simpan transaksi utama.
            $sale = $user->sales()->create([
                'invoice_number' => 'SV-'
                    .now()->format('YmdHis')
                    .'-'
                    .strtoupper(Str::random(6)),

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

                // Laba item setelah alokasi diskon.
                $itemGrossProfit = $prepared['subtotal']
                    ->minus($prepared['discount'])
                    ->minus($prepared['total_cost']);

                // Simpan snapshot produk dan perhitungan
                // diskon serta laba saat transaksi.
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

                    'discount_amount' => $money(
                        $prepared['discount']
                    ),

                    'total_cost' => $money(
                        $prepared['total_cost']
                    ),

                    'gross_profit' => $money(
                        $itemGrossProfit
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
