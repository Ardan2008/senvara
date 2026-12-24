<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\PlatformBusinessAccountQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformBusinessAccountQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_dataset_returns_empty_items_and_documented_pagination(): void
    {
        $result = app(PlatformBusinessAccountQueryService::class)->paginate();

        $this->assertSame([], $result['items']);
        $this->assertSame([
            'current_page' => 1,
            'per_page' => 15,
            'last_page' => 1,
            'total' => 0,
        ], $result['pagination']);
    }

    public function test_result_contains_only_business_owners_and_exact_metadata_fields(): void
    {
        $owner = $this->createAccount('Coffee Corner', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Platform Owner', User::ROLE_PLATFORM_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Platform Admin', User::ROLE_PLATFORM_ADMIN, User::STATUS_INACTIVE);

        $result = app(PlatformBusinessAccountQueryService::class)->paginate();

        $this->assertSame([
            'id' => $owner->id,
            'display_name' => 'Coffee Corner',
            'registered_at' => $owner->created_at->timezone(config('app.timezone'))->toIso8601String(),
            'status' => User::STATUS_ACTIVE,
        ], $result['items'][0]);
        $this->assertSame(['id', 'display_name', 'registered_at', 'status'], array_keys($result['items'][0]));
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function test_search_matches_partial_names_without_case_sensitivity(): void
    {
        $match = $this->createAccount('Coffee Corner', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Tea House', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $result = app(PlatformBusinessAccountQueryService::class)->paginate(['search' => 'COFFEE']);

        $this->assertSame([$match->id], array_column($result['items'], 'id'));
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function test_status_filter_returns_only_accounts_with_requested_status(): void
    {
        $active = $this->createAccount('Active Business', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Inactive Business', User::ROLE_BUSINESS_OWNER, User::STATUS_INACTIVE);

        $result = app(PlatformBusinessAccountQueryService::class)->paginate(['status' => User::STATUS_ACTIVE]);

        $this->assertSame([$active->id], array_column($result['items'], 'id'));
        $this->assertSame(1, $result['pagination']['total']);
    }

    public function test_order_is_created_at_descending_then_id_descending(): void
    {
        $older = $this->createAccount('Older', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $sameTimeFirst = $this->createAccount('Same time first', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $sameTimeSecond = $this->createAccount('Same time second', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $sameTime = now()->subDay();
        $older->forceFill(['created_at' => $sameTime->copy()->subDay()])->save();
        $sameTimeFirst->forceFill(['created_at' => $sameTime])->save();
        $sameTimeSecond->forceFill(['created_at' => $sameTime])->save();

        $result = app(PlatformBusinessAccountQueryService::class)->paginate();

        $this->assertSame([
            $sameTimeSecond->id,
            $sameTimeFirst->id,
            $older->id,
        ], array_column($result['items'], 'id'));
    }

    public function test_pagination_uses_documented_shape_across_pages(): void
    {
        $first = $this->createAccount('First', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $second = $this->createAccount('Second', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $third = $this->createAccount('Third', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $pageOne = app(PlatformBusinessAccountQueryService::class)->paginate(['page' => 1, 'per_page' => 2]);
        $pageTwo = app(PlatformBusinessAccountQueryService::class)->paginate(['page' => 2, 'per_page' => 2]);

        $this->assertSame([$third->id, $second->id], array_column($pageOne['items'], 'id'));
        $this->assertSame([$first->id], array_column($pageTwo['items'], 'id'));
        $this->assertSame([
            'current_page' => 1,
            'per_page' => 2,
            'last_page' => 2,
            'total' => 3,
        ], $pageOne['pagination']);
        $this->assertSame(2, $pageTwo['pagination']['current_page']);
    }

    public function test_out_of_range_page_is_empty_and_preserves_matching_total(): void
    {
        $this->createAccount('First', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Second', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);
        $this->createAccount('Third', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $result = app(PlatformBusinessAccountQueryService::class)->paginate([
            'page' => 3,
            'per_page' => 2,
        ]);

        $this->assertSame([], $result['items']);
        $this->assertSame([
            'current_page' => 3,
            'per_page' => 2,
            'last_page' => 2,
            'total' => 3,
        ], $result['pagination']);
    }

    public function test_per_page_accepts_minimum_and_maximum_values(): void
    {
        $this->createAccount('One', User::ROLE_BUSINESS_OWNER, User::STATUS_ACTIVE);

        $minimum = app(PlatformBusinessAccountQueryService::class)->paginate(['per_page' => 1]);
        $maximum = app(PlatformBusinessAccountQueryService::class)->paginate(['per_page' => 100]);

        $this->assertSame(1, $minimum['pagination']['per_page']);
        $this->assertSame(100, $maximum['pagination']['per_page']);
    }

    public function test_invalid_query_values_fail_at_service_validation_boundary(): void
    {
        $invalidFilters = [
            [['search' => str_repeat('x', 101)], 'search'],
            [['status' => 'pending'], 'status'],
            [['page' => 0], 'page'],
            [['per_page' => 0], 'per_page'],
            [['per_page' => 101], 'per_page'],
        ];

        foreach ($invalidFilters as [$filters, $field]) {
            try {
                app(PlatformBusinessAccountQueryService::class)->paginate($filters);
                $this->fail("Expected {$field} validation to fail.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
    }

    private function createAccount(string $name, string $role, string $status): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill([
            'role' => $role,
            'status' => $status,
        ])->save();

        return $user->refresh();
    }
}
