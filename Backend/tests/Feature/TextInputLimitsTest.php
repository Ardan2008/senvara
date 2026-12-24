<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

class TextInputLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_text_descriptions_accept_the_text_column_safe_limit_and_reject_one_character_more(): void
    {
        $owner = User::factory()->create();
        $token = JWTAuth::fromUser($owner);
        $description = str_repeat('😀', 16000);
        $tooLong = $description.'x';

        $category = $this->withToken($token)->postJson('/api/categories', [
            'name' => 'Description Category',
            'description' => $description,
        ]);
        $category->assertCreated();
        $this->assertSame(16000, mb_strlen($category->json('data.description')));

        $this->withToken($token)->postJson('/api/categories', [
            'name' => 'Too Long Category',
            'description' => $tooLong,
        ])->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->withToken($token)->putJson('/api/categories/'.$category->json('data.id'), [
            'description' => $description,
        ])->assertOk();
        $this->withToken($token)->putJson('/api/categories/'.$category->json('data.id'), [
            'description' => $tooLong,
        ])->assertUnprocessable()->assertJsonValidationErrors('description');

        $product = $this->withToken($token)->postJson('/api/products', [
            'name' => 'Description Product',
            'sku' => 'DESCRIPTION-001',
            'description' => $description,
            'cost_price' => '1.00',
            'selling_price' => '2.00',
        ]);
        $product->assertCreated();

        $this->withToken($token)->postJson('/api/products', [
            'name' => 'Too Long Product',
            'sku' => 'DESCRIPTION-002',
            'description' => $tooLong,
            'cost_price' => '1.00',
            'selling_price' => '2.00',
        ])->assertUnprocessable()->assertJsonValidationErrors('description');

        $this->withToken($token)->putJson('/api/products/'.$product->json('data.id'), [
            'description' => $description,
        ])->assertOk();

        $this->withToken($token)->putJson('/api/products/'.$product->json('data.id'), [
            'description' => $tooLong,
        ])->assertUnprocessable()->assertJsonValidationErrors('description');

        $expense = $this->withToken($token)->postJson('/api/expenses', [
            'name' => 'Description Expense',
            'category' => 'Operations',
            'description' => $description,
            'amount' => '1.00',
            'expense_date' => '2026-12-21',
        ]);
        $expense->assertCreated();

        $this->withToken($token)->postJson('/api/expenses', [
            'name' => 'Too Long Expense',
            'category' => 'Operations',
            'description' => $tooLong,
            'amount' => '1.00',
            'expense_date' => '2026-12-21',
        ])->assertUnprocessable()->assertJsonValidationErrors('description');

        $this->withToken($token)->putJson('/api/expenses/'.$expense->json('data.id'), [
            'description' => $description,
        ])->assertOk();

        $expenseUpdate = $this->withToken($token)->putJson('/api/expenses/'.$expense->json('data.id'), [
            'description' => $tooLong,
        ]);
        $expenseUpdate->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->assertStringNotContainsString('SQLSTATE', $expenseUpdate->getContent());

        $this->assertDatabaseHas('categories', ['id' => $category->json('data.id')]);
        $this->assertDatabaseHas('products', ['id' => $product->json('data.id')]);
        $this->assertDatabaseHas('expenses', ['id' => $expense->json('data.id')]);
    }
}
