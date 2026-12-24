<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->foreignId('source_message_id')->nullable()->constrained('ai_messages')->nullOnDelete();
            $table->string('recommendation_type', 60);
            $table->string('title', 180);
            $table->text('description');
            $table->text('reasoning');
            $table->string('priority', 20);
            $table->string('status', 20)->default('pending');
            $table->json('supporting_data');
            $table->timestamp('data_snapshot_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->char('finding_hash', 64);
            $table->timestamps();

            $table->unique(['user_id', 'finding_hash']);
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['user_id', 'priority', 'created_at']);
            $table->index(
                ['user_id', 'recommendation_type', 'created_at'],
                'br_user_type_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_recommendations');
    }
};
