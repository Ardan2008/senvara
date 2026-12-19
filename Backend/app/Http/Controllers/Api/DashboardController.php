<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class DashboardController extends Controller
{
    /**
     * Display dashboard summary for authenticated owner.
     */
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'period' => 'nullable|in:today,7days,30days',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        /** @var User $user */
        $user = auth('api')->user();

        $period = $request->input('period', '7days');

        $endDate = Carbon::today();
        $startDate = match ($period) {
            'today' => $endDate->copy(),
            '30days' => $endDate->copy()->subDays(29),
            default => $endDate->copy()->subDays(6),
        };

        $startDateTime = $startDate->copy()->startOfDay();
        $endDateTime = $endDate->copy()->endOfDay();

        // Sales summary.
        $sales = $user->sales()
            ->whereBetween('sold_at', [$startDateTime, $endDateTime]);

        $salesSummary = (clone $sales)
            ->selectRaw('
                COUNT(*) as total_transactions,
                COALESCE(SUM(total), 0) as total_sales,
                COALESCE(SUM(gross_profit), 0) as gross_profit
            ')
            ->first();

        // Expense summary.
        $totalExpenses = $user->expenses()
            ->whereBetween('expense_date', [
                $startDate->toDateString(),
                $endDate->toDateString(),
            ])
            ->sum('amount');

        $grossProfit = (float) $salesSummary->gross_profit;
        $totalExpenses = (float) $totalExpenses;

        // Daily sales chart.
        $dailySales = (clone $sales)
            ->selectRaw('
                DATE(sold_at) as date,
                COUNT(*) as total_transactions,
                COALESCE(SUM(total), 0) as total_sales
            ')
            ->groupBy(DB::raw('DATE(sold_at)'))
            ->orderBy('date')
            ->get();

        // Top five products by quantity sold.
        $topProducts = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.user_id', $user->id)
            ->whereBetween('sales.sold_at', [
                $startDateTime,
                $endDateTime,
            ])
            ->selectRaw('
                sale_items.product_name,
                SUM(sale_items.quantity) as total_quantity,
                SUM(sale_items.subtotal) as total_sales
            ')
            ->groupBy('sale_items.product_name')
            ->orderByDesc('total_quantity')
            ->limit(5)
            ->get();

        // Inventory summary: active products only.
        $activeProducts = $user->products()
            ->where('is_active', true);

        $inventorySummary = [
            'total_products' => (clone $activeProducts)->count(),
            'low_stock' => (clone $activeProducts)
                ->where('stock', '>', 0)
                ->whereColumn('stock', '<=', 'minimum_stock')
                ->count(),
            'out_of_stock' => (clone $activeProducts)
                ->where('stock', 0)
                ->count(),
        ];

        return response()->json([
            'status' => 'success',
            'message' => 'Dashboard retrieved successfully.',
            'data' => [
                'period' => [
                    'filter' => $period,
                    'start_date' => $startDate->toDateString(),
                    'end_date' => $endDate->toDateString(),
                ],
                'summary' => [
                    'total_sales' => (float) $salesSummary->total_sales,
                    'total_transactions' => (int) $salesSummary->total_transactions,
                    'gross_profit' => $grossProfit,
                    'total_expenses' => $totalExpenses,
                    'estimated_net_profit' => $grossProfit - $totalExpenses,
                ],
                'daily_sales' => $dailySales,
                'top_products' => $topProducts,
                'inventory' => $inventorySummary,
            ],
        ]);
    }
}
