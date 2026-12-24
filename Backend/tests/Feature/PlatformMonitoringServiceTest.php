<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\PlatformMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformMonitoringServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_account_statistics_are_zero_when_there_are_no_users(): void
    {
        $statistics = app(PlatformMonitoringService::class)->businessAccountStatistics();

        $this->assertSame([
            'total_business_accounts' => 0,
            'active_business_accounts' => 0,
            'inactive_business_accounts' => 0,
        ], $statistics);
    }

    public function test_business_account_statistics_count_active_and_inactive_business_owners(): void
    {
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_INACTIVE);

        $statistics = app(PlatformMonitoringService::class)->businessAccountStatistics();

        $this->assertSame([
            'total_business_accounts' => 3,
            'active_business_accounts' => 2,
            'inactive_business_accounts' => 1,
        ], $statistics);
    }

    public function test_platform_accounts_are_excluded_from_business_account_statistics(): void
    {
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_PLATFORM_OWNER, User::STATUS_ACTIVE);
        $this->createAccount(User::ROLE_PLATFORM_ADMIN, User::STATUS_INACTIVE);

        $statistics = app(PlatformMonitoringService::class)->businessAccountStatistics();

        $this->assertSame([
            'total_business_accounts' => 1,
            'active_business_accounts' => 1,
            'inactive_business_accounts' => 0,
        ], $statistics);
    }

    public function test_service_returns_aggregate_counts_without_individual_account_data(): void
    {
        $this->createAccount(User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $statistics = app(PlatformMonitoringService::class)->businessAccountStatistics();

        $this->assertSame([
            'total_business_accounts',
            'active_business_accounts',
            'inactive_business_accounts',
        ], array_keys($statistics));
        $this->assertContainsOnly('int', $statistics);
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
}
