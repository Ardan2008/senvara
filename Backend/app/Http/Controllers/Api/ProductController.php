<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Tymon\JWTAuth\Facades\JWTAuth;

class ProductController extends Controller
{
    /**
     * Display products belonging to the authenticated Owner.
     */
    public function index(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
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

        $products = $user->products()
            ->with('category:id,name')
            ->when(
                ! empty($filters['search']),
                function ($query) use ($filters) {
                    $search = $filters['search'];

                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%");
                    });
                }
            )
            ->when(
                array_key_exists('category_id', $filters)
                    && $filters['category_id'] !== null,
                fn ($query) => $query->where(
                    'category_id',
                    $filters['category_id']
                )
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn ($query) => $query->where(
                    'is_active',
                    $filters['is_active']
                )
            )
            ->latest()
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'status' => 'success',
            'message' => 'Products retrieved successfully.',
            'data' => $products,
        ]);
    }

    /**
     * Suggest the next sequential SKU for the given product name.
     */
    public function nextSku(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'name' => ['nullable', 'string', 'max:150'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $name = (string) ($validator->validated()['name'] ?? '');
        $sku = $this->generateNextSku($user, $name);

        return response()->json([
            'status' => 'success',
            'message' => 'Next SKU generated successfully.',
            'data' => [
                'sku' => $sku,
            ],
        ]);
    }

    /**
     * Store a new product.
     */
    public function store(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $input = $this->normalizeSkuInput($request->all());

        $validator = Validator::make($input, [
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('user_id', $user->id)
                    ->where('is_active', true),
            ],
            'name' => ['required', 'string', 'max:150'],
            'sku' => [
                'required',
                'string',
                'max:100',
                $this->uniqueSkuRule($user),
            ],
            'description' => ['nullable', 'string', 'max:16000'],
            'cost_price' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'selling_price' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'minimum_stock' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'unit' => ['sometimes', 'required', 'string', 'max:30'],
            'image' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $product = $user->products()->create(
                $validator->validated()
            );
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateSkuResponse();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Product created successfully.',
            'data' => $product->load('category:id,name'),
        ], 201);
    }

    /**
     * Display a specific product.
     */
    public function show(int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $product = $user->products()
            ->with('category:id,name')
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Product retrieved successfully.',
            'data' => $product,
        ]);
    }

    /**
     * Update a product.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $product = $user->products()->findOrFail($id);

        $input = $this->normalizeSkuInput($request->all());

        $validator = Validator::make($input, [
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($user, $product): void {
                    if ($value === null || (int) $value === (int) $product->category_id) {
                        return;
                    }

                    $isActiveOwnerCategory = $user->categories()
                        ->whereKey($value)
                        ->where('is_active', true)
                        ->exists();

                    if (! $isActiveOwnerCategory) {
                        $fail('The selected category is invalid or inactive.');
                    }
                },
            ],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                $this->uniqueSkuRule($user, $product->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:16000'],
            'cost_price' => [
                'sometimes',
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'selling_price' => [
                'sometimes',
                'required',
                'numeric',
                'decimal:0,2',
                'min:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'minimum_stock' => ['sometimes', 'integer', 'min:0', 'max:4294967295'],
            'unit' => ['sometimes', 'required', 'string', 'max:30'],
            'image' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $product->update($validator->validated());
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateSkuResponse();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Product updated successfully.',
            'data' => $product->fresh()->load('category:id,name'),
        ]);
    }

    /**
     * Delete a product.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $product = $user->products()->findOrFail($id);

        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Product deleted successfully.',
        ]);
    }

    private function normalizeSkuInput(array $input): array
    {
        if (array_key_exists('sku', $input) && is_string($input['sku'])) {
            $input['sku'] = trim($input['sku']);
        }

        return $input;
    }

    private function uniqueSkuRule(User $user, ?int $ignoreProductId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($user, $ignoreProductId): void {
            if (! is_string($value)) {
                return;
            }

            $normalizedSku = Str::lower(trim($value));

            if ($normalizedSku === '') {
                return;
            }

            $query = $user->products()
                ->whereRaw('LOWER(sku) = ?', [$normalizedSku]);

            if ($ignoreProductId !== null) {
                $query->whereKeyNot($ignoreProductId);
            }

            if ($query->exists()) {
                $fail('The SKU has already been taken.');
            }
        };
    }

    private function duplicateSkuResponse(): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Validation failed.',
            'errors' => [
                'sku' => ['The SKU has already been taken.'],
            ],
        ], 422);
    }

    private function buildSkuPrefix(string $name): string
    {
        $ascii = Str::upper(Str::ascii($name));
        $normalized = (string) preg_replace('/[^A-Z0-9]+/', '-', $ascii);
        $trimmed = trim($normalized, '-');

        if ($trimmed === '') {
            return '';
        }

        return rtrim(substr($trimmed, 0, 90), '-');
    }

    private function generateNextSku(User $user, string $name): string
    {
        $prefix = $this->buildSkuPrefix($name);

        if ($prefix === '') {
            return '';
        }

        $existingSkus = $user->products()
            ->whereRaw('UPPER(sku) LIKE ?', [$prefix.'-%'])
            ->pluck('sku');

        $maxNumber = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'-(\d+)$/i';

        foreach ($existingSkus as $existingSku) {
            if (preg_match($pattern, (string) $existingSku, $matches) === 1) {
                $number = (int) $matches[1];
                if ($number > $maxNumber) {
                    $maxNumber = $number;
                }
            }
        }

        $nextNumber = $maxNumber + 1;

        return $prefix.'-'.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
