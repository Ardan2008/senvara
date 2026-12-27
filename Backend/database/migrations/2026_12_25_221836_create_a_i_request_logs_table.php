<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_request_logs', function (Blueprint $table) {
            $table->id();

            $table->uuid('request_id')->index();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('operation', 30);
            $table->string('outcome', 20);
            $table->unsignedSmallInteger('http_status');
            $table->unsignedBigInteger('duration_ms');

            $table->string('failure_category', 100)->nullable();
            $table->unsignedSmallInteger('provider_http_status')->nullable();

            $table->boolean('retryable')->default(false);
            $table->unsignedSmallInteger('retry_count')->default(0);

            $table->timestamps();

            $table->index(['outcome', 'created_at']);
            $table->index(['operation', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_request_logs');
    }
};
