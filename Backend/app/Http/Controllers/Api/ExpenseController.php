<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;

class ExpenseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => [
                'sometimes',
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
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

        $expenses = $user->expenses()
            ->when(
                ! empty($filters['search']),
                fn ($query) => $query->where(
                    'name',
                    'like',
                    '%'.$filters['search'].'%'
                )
            )
            ->when(
                ! empty($filters['category']),
                fn ($query) => $query->where(
                    'category',
                    $filters['category']
                )
            )
            ->when(
                ! empty($filters['start_date']),
                fn ($query) => $query->whereDate(
                    'expense_date',
                    '>=',
                    $filters['start_date']
                )
            )
            ->when(
                ! empty($filters['end_date']),
                fn ($query) => $query->whereDate(
                    'expense_date',
                    '<=',
                    $filters['end_date']
                )
            )
            ->latest('expense_date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'status' => 'success',
            'message' => 'Expenses retrieved successfully.',
            'data' => $expenses,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:16000'],
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'gt:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'expense_date' => ['required', 'date'],
            'payment_method' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
            ],
            'receipt_image' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $expense = $user->expenses()->create(
            $validator->validated()
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Expense created successfully.',
            'data' => $expense,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $expense = $user->expenses()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'message' => 'Expense retrieved successfully.',
            'data' => $expense,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $expense = $user->expenses()->findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category' => ['sometimes', 'required', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:16000'],
            'amount' => [
                'sometimes',
                'required',
                'numeric',
                'decimal:0,2',
                'gt:0',
                'max:9999999999999.99',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_float($value) && (! is_finite($value) || abs($value) >= Money::MAX_SAFE_FLOAT)) {
                        $fail('Large monetary values must be provided as a string to preserve precision.');
                    }
                },
            ],
            'expense_date' => ['sometimes', 'required', 'date'],
            'payment_method' => [
                'sometimes',
                'nullable',
                'string',
                'max:50',
            ],
            'receipt_image' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $expense->update($validator->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Expense updated successfully.',
            'data' => $expense->fresh(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $user = JWTAuth::parseToken()->authenticate();

        $expense = $user->expenses()->findOrFail($id);

        $expense->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Expense deleted successfully.',
        ]);
    }
}
