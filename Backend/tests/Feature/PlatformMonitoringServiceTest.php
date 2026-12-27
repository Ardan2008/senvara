<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\PlatformMonitoringService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformMonitoringServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_statistics_return_zero_values_without_business_accounts(): void
    {
        $statistics = app(PlatformMonitoringService::class)->statistics();

        $this->assertSame([
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
        ], $statistics['business_accounts']);

        $this->assertSame([
            'total_products' => 0,
            'total_sales' => 0,
        ], $statistics['platform_overview']);

        $this->assertSame(0, $statistics['business_activity']['total_transactions']);
        $this->assertSame('0.00', $statistics['business_activity']['total_revenue']);
        $this->assertCount(7, $statistics['business_activity']['daily_transactions']);
        $this->assertCount(7, $statistics['business_activity']['daily_revenue']);

        $this->assertSame(0, $statistics['ai_usage']['total_requests']);
        $this->assertSame(0, $statistics['ai_usage']['successful_requests']);
        $this->assertSame(0, $statistics['ai_usage']['failed_requests']);
        $this->assertSame(0, $statistics['ai_usage']['active_businesses']);
        $this->assertSame(0, $statistics['ai_usage']['recommendations_generated']);
        $this->assertCount(7, $statistics['ai_usage']['tools']);
    }

    public function test_business_account_statistics_count_active_and_inactive_business_owners(): void
    {
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_INACTIVE);

        $statistics = app(PlatformMonitoringService::class)->statistics();

        $this->assertSame([
            'total' => 3,
            'active' => 2,
            'inactive' => 1,
        ], $statistics['business_accounts']);
    }

    public function test_platform_accounts_are_excluded_from_business_account_statistics(): void
    {
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_PLATFORM_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_PLATFORM_ADMIN, User::STATUS_INACTIVE);

        $statistics = app(PlatformMonitoringService::class)->statistics();

        $this->assertSame([
            'total' => 1,
            'active' => 1,
            'inactive' => 0,
        ], $statistics['business_accounts']);
    }

    public function test_platform_owner_and_admin_receive_the_same_aggregate_statistics(): void
    {
        $ownerStatistics = app(PlatformMonitoringService::class)->statistics();
        $adminStatistics = app(PlatformMonitoringService::class)->statistics();

        $this->assertSame($ownerStatistics, $adminStatistics);
    }

    public function test_monitoring_statistics_have_the_expected_dashboard_structure(): void
    {
        $statistics = app(PlatformMonitoringService::class)->statistics();

        $this->assertSame([
            'business_accounts',
            'business_activity',
            'platform_overview',
            'ai_usage',
        ], array_keys($statistics));

        $this->assertSame([
            'period',
            'total_transactions',
            'total_revenue',
            'daily_transactions',
            'daily_revenue',
        ], array_keys($statistics['business_activity']));

        $this->assertSame([
            'period',
            'total_requests',
            'successful_requests',
            'failed_requests',
            'active_businesses',
            'recommendations_generated',
            'tools',
        ], array_keys($statistics['ai_usage']));
    }

    public function test_business_activity_includes_aggregated_revenue_per_day(): void
    {
        $owner = $this->createAccount(
            User::ROLE_BUSINESS_OWNER,
            User::STATUS_ACTIVE
        );

        $today = now()->startOfDay();
        $yesterday = $today->copy()->subDay();

        $this->insertSale($owner, 'MON-001', $today, '150000.00');
        $this->insertSale($owner, 'MON-002', $today, '75000.00');
        $this->insertSale($owner, 'MON-003', $yesterday, '50000.00');

        $statistics = app(PlatformMonitoringService::class)->statistics();
        $activity = $statistics['business_activity'];

        $this->assertSame(3, $activity['total_transactions']);
        $this->assertSame('275000.00', $activity['total_revenue']);

        $this->assertCount(7, $activity['daily_transactions']);
        $this->assertCount(7, $activity['daily_revenue']);

        $todayKey = $today->toDateString();
        $yesterdayKey = $yesterday->toDateString();

        $todayRevenue = collect($activity['daily_revenue'])
            ->firstWhere('date', $todayKey);

        $yesterdayRevenue = collect($activity['daily_revenue'])
            ->firstWhere('date', $yesterdayKey);

        $this->assertNotNull($todayRevenue);
        $this->assertNotNull($yesterdayRevenue);

        $this->assertSame('225000.00', $todayRevenue['total']);
        $this->assertSame('50000.00', $yesterdayRevenue['total']);
    }

    public function test_business_activity_excludes_platform_accounts_and_old_sales(): void
    {
        $owner = $this->createAccount(
            User::ROLE_BUSINESS_OWNER,
            User::STATUS_ACTIVE
        );

        $platformOwner = $this->createAccount(
            User::ROLE_PLATFORM_OWNER,
            User::STATUS_ACTIVE
        );

        $today = now()->startOfDay();

        $this->insertSale($owner, 'MON-004', $today, '100000.00');

        $this->insertSale(
            $owner,
            'MON-005',
            $today->copy()->subDays(8),
            '900000.00'
        );

        $this->insertSale(
            $platformOwner,
            'MON-006',
            $today,
            '500000.00'
        );

        $activity = app(PlatformMonitoringService::class)
            ->statistics()['business_activity'];

        $this->assertSame(1, $activity['total_transactions']);
        $this->assertSame('100000.00', $activity['total_revenue']);
    }

    private function createAccount(string $role, string $status): User
    {
        $user = User::factory()->create();

        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ])->save();

        return $user;
    }

    private function insertSale(
        User $user,
        string $invoiceNumber,
        CarbonInterface $soldAt,
        string $total
    ): void {
        $timestamp = now();

        DB::table('sales')->insert([
            'user_id' => $user->id,
            'invoice_number' => $invoiceNumber,
            'sold_at' => $soldAt,
            'subtotal' => $total,
            'discount' => '0.00',
            'total' => $total,
            'total_cost' => '0.00',
            'gross_profit' => $total,
            'payment_method' => 'cash',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }
}
