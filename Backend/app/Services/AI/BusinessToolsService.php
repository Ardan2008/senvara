<?php

namespace App\Services\AI;

use App\Models\User;
use App\Support\Money;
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
            'total_sales' => Money::fromCents(Money::toSignedCents($summary->total_sales)),
            'gross_profit' => Money::fromCents(Money::toSignedCents($summary->gross_profit)),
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
                sale_items.product_id,
                sale_items.product_name,
                sale_items.sku,
                SUM(sale_items.quantity) as total_quantity,
                SUM(
                    sale_items.subtotal - sale_items.discount_amount
                ) as total_sales
            ')
            ->groupBy(
                'sale_items.product_id',
                'sale_items.product_name',
                'sale_items.sku'
            )
            ->orderByDesc('total_quantity')
            ->limit(5)
            ->get();

        return [
            'period' => $period,
            'products' => $products->map(fn ($product) => [
                'product_id' => $product->product_id !== null ? (int) $product->product_id : null,
                'product_name' => $product->product_name,
                'sku' => $product->sku,
                'total_quantity' => (int) $product->total_quantity,
                'total_sales' => Money::fromCents(Money::toSignedCents($product->total_sales)),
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

        $totalSalesCents = Money::toSignedCents($salesData->total_sales);
        $totalCostCents = Money::toSignedCents($salesData->total_cost);
        $grossProfitCents = Money::toSignedCents($salesData->gross_profit);
        $expensesCents = Money::toSignedCents($totalExpenses);
        $estimatedNetProfitCents = $grossProfitCents->minus($expensesCents);

        return [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_sales' => Money::fromCents($totalSalesCents),
            'total_cost' => Money::fromCents($totalCostCents),
            'gross_profit' => Money::fromCents($grossProfitCents),
            'total_expenses' => Money::fromCents($expensesCents),
            'estimated_net_profit' => Money::fromCents($estimatedNetProfitCents),
            'note' => 'Estimated net profit only includes recorded expenses.',
        ];
    }

    /**
     * Get product information as context for AI promotion ideas.
     * This method does not generate or execute promotions.
     */
    public function generatePromotionIdea(
        User $user,
        ?int $productId = null,
        ?callable $onProduct = null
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
        }

        return DB::transaction(function () use ($query, $onProduct): array {
            $total = (clone $query)->count();
            $products = [];

            foreach ($query->orderBy('name')->cursor() as $product) {
                $productData = [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'cost_price' => (string) $product->cost_price,
                    'selling_price' => (string) $product->selling_price,
                    'stock' => $product->stock,
                    'minimum_stock' => $product->minimum_stock,
                    'unit' => $product->unit,
                ];

                if ($onProduct !== null) {
                    $onProduct($productData, $total);
                }

                $products[] = $productData;
            }

            return [
                'total' => $total,
                'products' => $products,
            ];
        });
    }

    /**
     * Get products with low stock.
     */
    public function getLowStockProducts(User $user, ?callable $onProduct = null): array
    {
        $query = $user->products()
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->select([
                'id',
                'name',
                'sku',
                'stock',
                'minimum_stock',
                'unit',
            ]);

        return DB::transaction(function () use ($query, $onProduct): array {
            $total = (clone $query)->count();
            $products = [];

            foreach ($query->orderBy('stock')->cursor() as $product) {
                $productData = $product->toArray();

                if ($onProduct !== null) {
                    $onProduct($productData, $total);
                }

                $products[] = $productData;
            }

            return [
                'total' => $total,
                'products' => $products,
            ];
        });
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

        $totalAmount = Money::fromCents(Money::toSignedCents((clone $expenses)->sum('amount')));
        $totalTransactions = (int) (clone $expenses)->count();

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
                'total_amount' => Money::fromCents(Money::toSignedCents($category->total_amount)),
            ])->toArray(),
        ];
    }

    /** Build bounded, owner-scoped chart snapshots from existing business records. */
    public function getChartData(
        User $user,
        string $type,
        string $period = '7days',
        int $limit = 5
    ): array {
        if (! in_array($type, ['sales_trend', 'revenue_vs_expenses', 'top_products'], true)) {
            throw new \InvalidArgumentException('Unsupported chart type.');
        }
        if (! in_array($period, ['today', '7days', '30days'], true)) {
            throw new \InvalidArgumentException('Unsupported chart period.');
        }
        if ($type === 'top_products' && ($limit < 1 || $limit > 10)) {
            throw new \InvalidArgumentException('Unsupported chart product limit.');
        }

        [$startDate, $endDate] = $this->getDateRange($period);
        $dateRange = [
            'period' => $period,
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ];

        if ($type === 'top_products') {
            $products = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.user_id', $user->id)
                ->whereBetween('sales.sold_at', [
                    $startDate->copy()->startOfDay(),
                    $endDate->copy()->endOfDay(),
                ])
                ->selectRaw('sale_items.product_id, sale_items.product_name, SUM(sale_items.quantity) as quantity_sold')
                ->groupBy('sale_items.product_id', 'sale_items.product_name')
                ->orderByDesc('quantity_sold')
                ->orderBy('sale_items.product_name')
                ->limit($limit)
                ->get()
                ->map(fn ($product) => [
                    'product_name' => (string) $product->product_name,
                    'quantity_sold' => (int) $product->quantity_sold,
                ])
                ->all();

            return [
                'type' => 'top_products',
                'title' => 'Top Products',
                ...$dateRange,
                'has_data' => $products !== [],
                'data' => $products,
            ];
        }

        $salesByDate = $user->sales()
            ->whereBetween('sold_at', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
            ])
            ->selectRaw('DATE(sold_at) as chart_date, COALESCE(SUM(total), 0) as revenue')
            ->groupBy('chart_date')
            ->pluck('revenue', 'chart_date');

        $expensesByDate = $user->expenses()
            ->whereDate('expense_date', '>=', $startDate->toDateString())
            ->whereDate('expense_date', '<=', $endDate->toDateString())
            ->selectRaw('expense_date as chart_date, COALESCE(SUM(amount), 0) as expenses')
            ->groupBy('chart_date')
            ->pluck('expenses', 'chart_date');

        $data = [];
        for ($day = $startDate->copy(); $day->lte($endDate); $day->addDay()) {
            $date = $day->toDateString();
            $row = [
                'date' => $date,
                'revenue' => Money::fromCents(Money::toSignedCents($salesByDate[$date] ?? 0)),
            ];
            if ($type === 'revenue_vs_expenses') {
                $row['expenses'] = Money::fromCents(Money::toSignedCents($expensesByDate[$date] ?? 0));
            }
            $data[] = $row;
        }

        $hasData = $type === 'sales_trend'
            ? $salesByDate->isNotEmpty()
            : $salesByDate->isNotEmpty() || $expensesByDate->isNotEmpty();

        return [
            'type' => $type,
            'title' => $type === 'sales_trend' ? 'Sales Trend' : 'Revenue vs. Expenses',
            ...$dateRange,
            'currency' => 'IDR',
            'has_data' => $hasData,
            'data' => $data,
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
