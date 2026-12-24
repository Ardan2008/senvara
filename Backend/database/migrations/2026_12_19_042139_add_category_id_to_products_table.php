<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasLegacyCategory = Schema::hasColumn('products', 'category');
        $hasCategoryId = Schema::hasColumn('products', 'category_id');

        // Migration lama mungkin sudah pernah dijalankan pada lingkungan lain.
        // Tanpa kolom sumber, jangan mengarang label historis atau mengubah relasi.
        if (! $hasLegacyCategory) {
            if (! $hasCategoryId) {
                throw new RuntimeException(
                    'Cannot migrate product categories: neither category nor category_id exists.'
                );
            }

            return;
        }

        if (! $hasCategoryId) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('category_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('categories')
                    ->nullOnDelete();
            });
        }

        // Backfill bersifat retryable: bila proses gagal, kolom legacy tetap ada.
        // Transaksi menghindari sebagian relasi tersimpan pada driver transactional.
        DB::transaction(function (): void {
            $products = DB::table('products')
                ->orderBy('id')
                ->select(['id', 'user_id', 'category', 'category_id'])
                ->cursor();

            foreach ($products as $product) {
                $legacyName = $product->category;

                if ($product->category_id !== null) {
                    $existing = DB::table('categories')
                        ->where('id', $product->category_id)
                        ->where('user_id', $product->user_id)
                        ->first(['id', 'name']);

                    if (
                        $existing === null ||
                        ($legacyName !== null && trim($legacyName) !== '' && $existing->name !== $legacyName)
                    ) {
                        throw new RuntimeException(
                            'Cannot safely backfill a product with a conflicting category_id.'
                        );
                    }

                    continue;
                }

                if ($legacyName === null || trim($legacyName) === '') {
                    continue;
                }

                // Query mengikuti collation database dan unique constraint aktual.
                $category = DB::table('categories')
                    ->where('user_id', $product->user_id)
                    ->where('name', $legacyName)
                    ->first(['id', 'name']);

                if ($category !== null && $category->name !== $legacyName) {
                    // Contoh: MySQL collation case-insensitive menemukan "Food"
                    // untuk legacy "food". Jangan hilangkan perbedaan nama diam-diam.
                    throw new RuntimeException(
                        'Cannot safely backfill category names that collide under database collation.'
                    );
                }

                if ($category === null) {
                    $now = date('Y-m-d H:i:s');
                    $categoryId = DB::table('categories')->insertGetId([
                        'user_id' => $product->user_id,
                        'name' => $legacyName,
                        'description' => null,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $categoryId = $category->id;
                }

                DB::table('products')
                    ->where('id', $product->id)
                    ->update(['category_id' => $categoryId]);
            }
        });

        // Kolom sumber dihapus hanya setelah seluruh backfill berhasil.
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('products', 'category_id')) {
            return;
        }

        if (! Schema::hasColumn('products', 'category')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('category', 100)->nullable();
            });
        }

        // Pulihkan nama kategori yang masih terhubung dan milik Owner produk.
        // Kategori tidak dihapus saat rollback.
        $products = DB::table('products')
            ->leftJoin('categories', function ($join) {
                $join->on('categories.id', '=', 'products.category_id')
                    ->on('categories.user_id', '=', 'products.user_id');
            })
            ->orderBy('products.id')
            ->select(
                'products.id',
                'products.category_id',
                'categories.id as joined_category_id',
                'categories.name as category_name'
            )
            ->cursor();

        foreach ($products as $product) {
            if ($product->category_id !== null && $product->joined_category_id === null) {
                throw new RuntimeException(
                    'Cannot safely rollback a product with a category owned by another Owner.'
                );
            }

            DB::table('products')
                ->where('id', $product->id)
                ->update(['category' => $product->category_name]);
        }

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
