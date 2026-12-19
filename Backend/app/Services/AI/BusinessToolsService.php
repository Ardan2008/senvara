<?php

namespace App\Services\AI;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BusinessToolsService
{
    /**
     * Get sales summary for a selected period.
     */
    public function getSalesSummary(
        User $user,
        string $period = '7days'
    ): array {
        [$startDate, $endDate] = $this->getDateRange($period);

        $sales = $user->sales()
            ->whereBetween('sold_at', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
            ]);

        $summary = $sales->selectRaw('
            COUNT(*) as total_transactions,
            COALESCE(SUM(total), 0) as total_sales,
            COALESCE(SUM(gross_profit), 0) as gross_profit
        ')->first();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_transactions' => (int) $summary->total_transactions,
            'total_sales' => (float) $summary->total_sales,
            'gross_profit' => (float) $summary->gross_profit,
        ];
    }

    /**
     * Get top five selling products.
     */
    public function getTopProducts(
        User $user,
        string $period = '7days'
    ): array {
        [$startDate, $endDate] = $this->getDateRange($period);

        $products = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.user_id', $user->id)
            ->whereBetween('sales.sold_at', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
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

        return [
            'period' => $period,
            'products' => $products->map(fn ($product) => [
                'product_name' => $product->product_name,
                'total_quantity' => (int) $product->total_quantity,
                'total_sales' => (float) $product->total_sales,
            ])->toArray(),
        ];
    }

    /**
     * Calculate gross profit and estimated net profit.
     */
    public function calculateProfit(
        User $user,
        string $period = '7days'
    ): array {
        [$startDate, $endDate] = $this->getDateRange($period);

        $sales = $user->sales()
            ->whereBetween('sold_at', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
            ]);

        $salesData = $sales->selectRaw('
            COALESCE(SUM(total), 0) as total_sales,
            COALESCE(SUM(total_cost), 0) as total_cost,
            COALESCE(SUM(gross_profit), 0) as gross_profit
        ')->first();

        $totalExpenses = $user->expenses()
        ->whereDate('expense_date', '>=', $startDate->toDateString())
        ->whereDate('expense_date', '<=', $endDate->toDateString())
        ->sum('amount');

        $grossProfit = (float) $salesData->gross_profit;
        $expenses = (float) $totalExpenses;

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_sales' => (float) $salesData->total_sales,
            'total_cost' => (float) $salesData->total_cost,
            'gross_profit' => $grossProfit,
            'total_expenses' => $expenses,
            'estimated_net_profit' => $grossProfit - $expenses,
            'note' => 'Estimated net profit only includes recorded expenses.',
        ];
    }

    /**
     * Get product information as context for AI promotion ideas.
     * This method does not generate or execute promotions.
     */
    public function generatePromotionIdea(
        User $user,
        ?int $productId = null
    ): array {
        $query = $user->products()
            ->where('is_active', true)
            ->select([
                'id',
                'name',
                'sku',
                'cost_price',
                'selling_price',
                'stock',
                'minimum_stock',
                'unit',
            ]);

        if ($productId !== null) {
            $query->where('id', $productId);
        } else {
            $query->orderByDesc('stock')->limit(10);
        }

        $products = $query->get();

        return [
            'products' => $products->map(function ($product) {
                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'cost_price' => (float) $product->cost_price,
                    'selling_price' => (float) $product->selling_price,
                    'stock' => $product->stock,
                    'minimum_stock' => $product->minimum_stock,
                    'unit' => $product->unit,
                ];
            })->toArray(),
        ];
    }

    /**
     * Get products with low stock.
     */
    public function getLowStockProducts(User $user): array
    {
        $products = $user->products()
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->orderBy('stock')
            ->get([
                'id',
                'name',
                'sku',
                'stock',
                'minimum_stock',
                'unit',
            ]);

        return [
            'total' => $products->count(),
            'products' => $products->toArray(),
        ];
    }

    /**
     * Get expense summary for a selected period.
     */
    public function getExpenseSummary(
        User $user,
        string $period = '7days'
    ): array {
        [$startDate, $endDate] = $this->getDateRange($period);

        $expenses = $user->expenses()
        ->whereDate('expense_date', '>=', $startDate->toDateString())
        ->whereDate('expense_date', '<=', $endDate->toDateString());

        $totalAmount = (float) (clone $expenses)->sum('amount');
        $totalTransactions = (clone $expenses)->count();

        $categories = (clone $expenses)
            ->selectRaw('
                category,
                COUNT(*) as total_transactions,
                SUM(amount) as total_amount
            ')
            ->groupBy('category')
            ->orderByDesc('total_amount')
            ->get();

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_expenses' => $totalAmount,
            'total_transactions' => $totalTransactions,
            'categories' => $categories->map(fn ($category) => [
                'category' => $category->category,
                'total_transactions' => (int) $category->total_transactions,
                'total_amount' => (float) $category->total_amount,
            ])->toArray(),
        ];
    }

    /**
     * Get date range based on selected period.
     */
    private function getDateRange(string $period): array
    {
        $endDate = Carbon::today(config('app.timezone'));

        $startDate = match ($period) {
            'today' => $endDate->copy(),
            '30days' => $endDate->copy()->subDays(29),
            default => $endDate->copy()->subDays(6),
        };

        return [$startDate, $endDate];
    }
}
