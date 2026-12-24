<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CategoryMigrationBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_upgrade_backfills_legacy_names_per_owner_without_normalizing_or_overwriting_existing_relations(): void
    {
        $migration = $this->migration();
        $migration->down();
        Schema::table('products', function ($table): void {
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
        });

        $ownerA = User::factory()->create();
        $ownerB = User::factory()->create();
        $existingA = $ownerA->categories()->create(['name' => 'Existing', 'is_active' => false]);
        $existingB = $ownerB->categories()->create(['name' => 'Existing']);

        $a1 = $this->legacyProduct($ownerA, 'Food');
        $a2 = $this->legacyProduct($ownerA, 'Food');
        $b1 = $this->legacyProduct($ownerB, 'Food');
        $preexisting = $this->legacyProduct($ownerA, 'Existing');
        $preexistingOtherOwner = $this->legacyProduct($ownerB, 'Existing');
        $alreadyLinked = $this->legacyProduct($ownerA, 'Existing', $existingA->id);
        $nullName = $this->legacyProduct($ownerA, null);
        $emptyName = $this->legacyProduct($ownerA, '');
        $spaceOnly = $this->legacyProduct($ownerA, '   ');
        $trimmedVariant = $this->legacyProduct($ownerA, ' Food ');
        $caseVariant = $this->legacyProduct($ownerA, 'food');

        $migration->up();

        $this->assertFalse(Schema::hasColumn('products', 'category'));
        $this->assertTrue(Schema::hasColumn('products', 'category_id'));
        $this->assertSame($this->categoryId($a1), $this->categoryId($a2));
        $this->assertNotSame($this->categoryId($a1), $this->categoryId($b1));
        $this->assertSame($existingA->id, $this->categoryId($preexisting));
        $this->assertFalse((bool) DB::table('categories')->where('id', $existingA->id)->value('is_active'));
        $this->assertSame($existingB->id, $this->categoryId($preexistingOtherOwner));
        $this->assertSame($existingA->id, $this->categoryId($alreadyLinked));
        $this->assertNull($this->categoryId($nullName));
        $this->assertNull($this->categoryId($emptyName));
        $this->assertNull($this->categoryId($spaceOnly));

        $this->assertSame(' Food ', DB::table('categories')->where('id', $this->categoryId($trimmedVariant))->value('name'));
        $this->assertSame('food', DB::table('categories')->where('id', $this->categoryId($caseVariant))->value('name'));
        $this->assertSame($ownerA->id, DB::table('categories')->where('id', $this->categoryId($a1))->value('user_id'));
        $this->assertSame($ownerB->id, DB::table('categories')->where('id', $this->categoryId($b1))->value('user_id'));
        $this->assertSame(2, DB::table('categories')->where('name', 'Existing')->count());
    }

    public function test_running_upgrade_again_without_legacy_column_does_not_invent_historical_categories(): void
    {
        $owner = User::factory()->create();
        $category = $owner->categories()->create(['name' => 'Current']);
        $productId = $this->productWithCategoryId($owner, $category->id);

        $this->migration()->up();

        $this->assertSame($category->id, $this->categoryId($productId));
        $this->assertSame(1, DB::table('categories')->where('user_id', $owner->id)->count());
        $this->assertFalse(Schema::hasColumn('products', 'category'));
    }

    public function test_rollback_copies_current_attached_names_and_keeps_user_categories(): void
    {
        $migration = $this->migration();
        $migration->down();
        $owner = User::factory()->create();
        $productId = $this->legacyProduct($owner, 'Legacy');
        $migration->up();

        $categoryId = $this->categoryId($productId);
        $migration->down();

        $this->assertSame('Legacy', DB::table('products')->where('id', $productId)->value('category'));
        $this->assertDatabaseHas('categories', ['id' => $categoryId, 'user_id' => $owner->id, 'name' => 'Legacy']);
    }

    public function test_rollback_records_category_changes_and_documents_deleted_category_loss(): void
    {
        $migration = $this->migration();
        $migration->down();
        $owner = User::factory()->create();
        $deletedProductId = $this->legacyProduct($owner, 'Old');
        $changedProductId = $this->legacyProduct($owner, 'Before');
        $migration->up();

        $newCategory = $owner->categories()->create(['name' => 'Created after upgrade']);
        DB::table('products')->where('id', $changedProductId)->update(['category_id' => $newCategory->id]);
        $deletedCategoryId = $this->categoryId($deletedProductId);
        DB::table('categories')->where('id', $deletedCategoryId)->delete();

        $migration->down();

        $this->assertNull(DB::table('products')->where('id', $deletedProductId)->value('category'));
        $this->assertSame('Created after upgrade', DB::table('products')->where('id', $changedProductId)->value('category'));
        $this->assertDatabaseHas('categories', ['id' => $newCategory->id, 'name' => 'Created after upgrade']);
    }

    public function test_upgrade_aborts_on_existing_category_id_that_would_cross_owner_or_lose_legacy_name(): void
    {
        $migration = $this->migration();
        $migration->down();
        Schema::table('products', function ($table): void {
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
        });
        $owner = User::factory()->create();
        $otherOwner = User::factory()->create();
        $foreign = $otherOwner->categories()->create(['name' => 'Legacy']);
        $productId = $this->legacyProduct($owner, 'Legacy', $foreign->id);

        try {
            $migration->up();
            $this->fail('Expected category migration to stop on a cross-owner category_id.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('conflicting category_id', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('products', 'category'));
        $this->assertSame('Legacy', DB::table('products')->where('id', $productId)->value('category'));
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_19_042139_add_category_id_to_products_table.php');
    }

    private function legacyProduct(User $owner, ?string $category, ?int $categoryId = null): int
    {
        $attributes = [
            'user_id' => $owner->id,
            'name' => 'Legacy product',
            'sku' => 'LEGACY-'.$owner->id.'-'.bin2hex(random_bytes(4)),
            'description' => null,
            'cost_price' => '1.00',
            'selling_price' => '2.00',
            'stock' => 1,
            'minimum_stock' => 0,
            'unit' => 'pcs',
            'image' => null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if (Schema::hasColumn('products', 'category')) {
            $attributes['category'] = $category;
        }

        if (Schema::hasColumn('products', 'category_id')) {
            $attributes['category_id'] = $categoryId;
        }

        return DB::table('products')->insertGetId($attributes);
    }

    private function productWithCategoryId(User $owner, int $categoryId): int
    {
        $id = $this->legacyProduct($owner, null);

        DB::table('products')->where('id', $id)->update(['category_id' => $categoryId]);

        return $id;
    }

    private function categoryId(int $productId): ?int
    {
        $id = DB::table('products')->where('id', $productId)->value('category_id');

        return $id === null ? null : (int) $id;
    }
}
