<?php

namespace App\Services\Platform;

use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PlatformMonitoringService
{
    private const AI_TOOLS = [
        'get_sales_summary',
        'get_top_products',
        'calculate_profit',
        'generate_promotion_idea',
        'get_low_stock_products',
        'get_expense_summary',
        'render_business_chart',
    ];

    public function statistics(): array
    {
        $startDate = CarbonImmutable::now()->startOfDay()->subDays(6);
        $endDate = CarbonImmutable::now()->endOfDay();

        return [
            'business_accounts' => $this->businessAccountStatistics(),
            'business_activity' => $this->businessActivityStatistics(
                $startDate,
                $endDate
            ),
            'platform_overview' => $this->platformOverviewStatistics(),
            'ai_usage' => $this->aiUsageStatistics(
                $startDate,
                $endDate
            ),
        ];
    }

    private function businessAccountStatistics(): array
    {
        $statistics = DB::table('users')
            ->where('role', User::ROLE_BUSINESS_OWNER)
            ->selectRaw(
                'COUNT(*) AS total,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS active,
                COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS inactive',
                [User::STATUS_ACTIVE, User::STATUS_INACTIVE],
            )
            ->first();

        return [
            'total' => (int) $statistics->total,
            'active' => (int) $statistics->active,
            'inactive' => (int) $statistics->inactive,
        ];
    }

    private function platformOverviewStatistics(): array
    {
        return [
            'total_products' => (int) DB::table('products')
                ->join('users', 'users.id', '=', 'products.user_id')
                ->where('users.role', User::ROLE_BUSINESS_OWNER)
                ->count('products.id'),

            'total_sales' => (int) DB::table('sales')
                ->join('users', 'users.id', '=', 'sales.user_id')
                ->where('users.role', User::ROLE_BUSINESS_OWNER)
                ->count('sales.id'),
        ];
    }

    private function businessActivityStatistics(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate
    ): array {
        $salesQuery = DB::table('sales')
            ->join('users', 'users.id', '=', 'sales.user_id')
            ->where('users.role', User::ROLE_BUSINESS_OWNER)
            ->whereBetween('sales.sold_at', [$startDate, $endDate]);

        $dailyStatistics = (clone $salesQuery)
            ->selectRaw(
                'DATE(sales.sold_at) AS activity_date,
                COUNT(*) AS total_transactions,
                COALESCE(SUM(sales.total), 0) AS total_revenue'
            )
            ->groupBy('activity_date')
            ->orderBy('activity_date')
            ->get()
            ->keyBy('activity_date');

        $dailyTransactions = [];
        $dailyRevenue = [];

        for ($date = $startDate; $date <= $endDate; $date = $date->addDay()) {
            $key = $date->toDateString();
            $daily = $dailyStatistics->get($key);

            $dailyTransactions[] = [
                'date' => $key,
                'total' => (int) ($daily->total_transactions ?? 0),
            ];

            $dailyRevenue[] = [
                'date' => $key,
                'total' => $this->formatAggregateAmount(
                    $daily->total_revenue ?? '0'
                ),
            ];
        }

        return [
            'period' => 'last_7_days',
            'total_transactions' => array_sum(
                array_column($dailyTransactions, 'total')
            ),
            'total_revenue' => $this->formatAggregateAmount(
                (clone $salesQuery)->sum('sales.total') ?? '0'
            ),
            'daily_transactions' => $dailyTransactions,
            'daily_revenue' => $dailyRevenue,
        ];
    }

    private function formatAggregateAmount(string|int|float $amount): string
    {
        return BigDecimal::of((string) $amount)
            ->toScale(2)
            ->__toString();
    }

    private function aiUsageStatistics(
        CarbonImmutable $startDate,
        CarbonImmutable $endDate
    ): array {
        $requestQuery = DB::table('ai_request_logs')
            ->join('users', 'users.id', '=', 'ai_request_logs.user_id')
            ->where('users.role', User::ROLE_BUSINESS_OWNER)
            ->whereBetween('ai_request_logs.created_at', [$startDate, $endDate]);

        $requestStatistics = (clone $requestQuery)
            ->selectRaw(
                'COUNT(*) AS total_requests,
                COALESCE(SUM(CASE WHEN ai_request_logs.outcome = ? THEN 1 ELSE 0 END), 0) AS successful_requests,
                COALESCE(SUM(CASE WHEN ai_request_logs.outcome = ? THEN 1 ELSE 0 END), 0) AS failed_requests',
                ['succeeded', 'failed'],
            )
            ->first();

        $activeBusinesses = (clone $requestQuery)
            ->where('users.status', User::STATUS_ACTIVE)
            ->distinct()
            ->count('ai_request_logs.user_id');

        $recommendationsGenerated = DB::table('business_recommendations')
            ->join(
                'users',
                'users.id',
                '=',
                'business_recommendations.user_id'
            )
            ->where('users.role', User::ROLE_BUSINESS_OWNER)
            ->whereBetween(
                'business_recommendations.created_at',
                [$startDate, $endDate]
            )
            ->count('business_recommendations.id');

        $toolCounts = DB::table('ai_messages')
            ->join(
                'ai_conversations',
                'ai_conversations.id',
                '=',
                'ai_messages.conversation_id'
            )
            ->join(
                'users',
                'users.id',
                '=',
                'ai_conversations.user_id'
            )
            ->where('users.role', User::ROLE_BUSINESS_OWNER)
            ->where('ai_messages.role', 'assistant')
            ->whereNotNull('ai_messages.tool_used')
            ->whereIn('ai_messages.tool_used', self::AI_TOOLS)
            ->whereBetween(
                'ai_messages.created_at',
                [$startDate, $endDate]
            )
            ->selectRaw('ai_messages.tool_used AS tool, COUNT(*) AS total')
            ->groupBy('ai_messages.tool_used')
            ->pluck('total', 'tool');

        $tools = [];

        foreach (self::AI_TOOLS as $tool) {
            $tools[] = [
                'tool' => $tool,
                'total' => (int) ($toolCounts[$tool] ?? 0),
            ];
        }

        return [
            'period' => 'last_7_days',
            'total_requests' => (int) $requestStatistics->total_requests,
            'successful_requests' => (int) $requestStatistics->successful_requests,
            'failed_requests' => (int) $requestStatistics->failed_requests,
            'active_businesses' => (int) $activeBusinesses,
            'recommendations_generated' => (int) $recommendationsGenerated,
            'tools' => $tools,
        ];
    }
}
