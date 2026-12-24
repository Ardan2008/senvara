<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('sale_id')
                ->constrained('sales')
                ->cascadeOnDelete();

            $table->foreignId('product_id')
                ->nullable()
                ->constrained('products')
                ->nullOnDelete();

            // Snapshot identitas produk saat transaksi dibuat.
            $table->string('product_name', 150);
            $table->string('sku', 100)->nullable();

            // Snapshot harga ketika transaksi dibuat.
            $table->decimal('cost_price', 15, 2);
            $table->decimal('selling_price', 15, 2);

            $table->unsignedInteger('quantity');

            $table->decimal('subtotal', 15, 2);
            $table->decimal('total_cost', 15, 2);
            $table->decimal('gross_profit', 15, 2);

            $table->timestamps();

            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
