<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class ExpenseControllerTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsOwner(User $user): self
    {
        $token = JWTAuth::fromUser($user);

        return $this->withToken($token);
    }

    private function createExpense(User $user, array $attributes = [])
    {
        return $user->expenses()->create(array_merge([
            'name' => 'Biaya Operasional',
            'category' => 'Operasional',
            'description' => 'Pengeluaran untuk operasional usaha.',
            'amount' => 150000,
            'expense_date' => '2026-12-19',
            'payment_method' => 'cash',
        ], $attributes));
    }

    public function test_owner_can_create_expense_with_valid_amount(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/expenses', [
                'name' => 'Pembelian Kemasan',
                'category' => 'Operasional',
                'amount' => '150000.50',
                'expense_date' => '2026-12-19',
                'payment_method' => 'cash',
            ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.amount', '150000.50');

        $this->assertDatabaseHas('expenses', [
            'user_id' => $user->id,
            'name' => 'Pembelian Kemasan',
            'amount' => '150000.50',
        ]);
    }

    public function test_expense_dates_accept_historical_and_future_dates_but_reject_impossible_dates(): void
    {
        $user = User::factory()->create();

        foreach (['2000-01-02', '2030-12-31'] as $date) {
            $this->actingAsOwner($user)->postJson('/api/expenses', [
                'name' => 'Date Expense',
                'category' => 'Operasional',
                'amount' => '10.00',
                'expense_date' => $date,
            ])->assertCreated()->assertJsonPath('data.expense_date', $date);
        }

        $this->actingAsOwner($user)->postJson('/api/expenses', [
            'name' => 'Invalid Date Expense',
            'category' => 'Operasional',
            'amount' => '10.00',
            'expense_date' => '2026-02-30',
        ])->assertUnprocessable()->assertJsonValidationErrors('expense_date');

        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_expense_creation_rejects_zero_and_negative_amounts(): void
    {
        $user = User::factory()->create();

        foreach (['0', '-100'] as $amount) {
            $response = $this->actingAsOwner($user)
                ->postJson('/api/expenses', [
                    'name' => 'Invalid Expense',
                    'category' => 'Operasional',
                    'amount' => $amount,
                    'expense_date' => '2026-12-19',
                ]);

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['amount']);
        }
    }

    public function test_expense_creation_rejects_more_than_two_decimal_places(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/expenses', [
                'name' => 'Invalid Expense',
                'category' => 'Operasional',
                'amount' => '100.123',
                'expense_date' => '2026-12-19',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_expense_creation_rejects_amount_above_decimal_limit(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/expenses', [
                'name' => 'Invalid Expense',
                'category' => 'Operasional',
                'amount' => '10000000000000.00',
                'expense_date' => '2026-12-19',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_expense_rejects_large_json_number_amount_that_cannot_preserve_cents(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsOwner($user)
            ->postJson('/api/expenses', [
                'name' => 'Large amount',
                'category' => 'Operasional',
                'amount' => 100000000000.01,
                'expense_date' => '2026-12-19',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_owner_can_update_expense_with_valid_amount(): void
    {
        $user = User::factory()->create();
        $expense = $this->createExpense($user);

        $response = $this->actingAsOwner($user)
            ->putJson("/api/expenses/{$expense->id}", [
                'amount' => '250000.75',
            ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.amount', '250000.75');

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'amount' => '250000.75',
        ]);
    }

    public function test_expense_update_rejects_invalid_amount(): void
    {
        $user = User::factory()->create();
        $expense = $this->createExpense($user);

        $response = $this->actingAsOwner($user)
            ->putJson("/api/expenses/{$expense->id}", [
                'amount' => '100.999',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        $this->assertDatabaseHas('expenses', [
            'id' => $expense->id,
            'amount' => '150000.00',
        ]);
    }

    public function test_expense_update_rejects_large_json_number_amount_that_cannot_preserve_cents(): void
    {
        $user = User::factory()->create();
        $expense = $this->createExpense($user);

        $response = $this->actingAsOwner($user)
            ->patchJson('/api/expenses/'.$expense->id, [
                'amount' => 100000000000.01,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_owner_cannot_access_another_owners_expense(): void
    {
        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();

        $expense = $this->createExpense($ownerA);

        $response = $this->actingAsOwner($ownerB)
            ->getJson("/api/expenses/{$expense->id}");

        $response->assertNotFound();
    }
}
