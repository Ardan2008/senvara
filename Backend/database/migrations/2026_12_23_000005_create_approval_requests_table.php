<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_recommendation_id')->nullable()->constrained('business_recommendations')->nullOnDelete();
            $table->string('product_name', 150);
            $table->string('action_type', 32);
            $table->string('target_field', 32);
            $table->decimal('current_value', 15, 2);
            $table->decimal('proposed_value', 15, 2);
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->text('decision_note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at'], 'apr_usr_status_idx');
            $table->index(['user_id', 'created_at'], 'apr_usr_created_idx');
            $table->index(['product_id', 'status'], 'apr_prod_status_idx');
            $table->index('source_recommendation_id', 'apr_rec_idx');
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('approval_request_id')->nullable()->constrained('approval_requests')->nullOnDelete();
            $table->string('product_name', 150);
            $table->unsignedInteger('previous_stock');
            $table->unsignedInteger('new_stock');
            $table->text('reason');
            $table->timestamps();

            $table->unique('approval_request_id', 'sta_req_uq');
            $table->index(['user_id', 'created_at'], 'sta_usr_created_idx');
            $table->index(['product_id', 'created_at'], 'sta_prod_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('approval_requests');
    }
};
