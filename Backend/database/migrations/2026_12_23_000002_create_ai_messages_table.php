<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')
                ->constrained('ai_conversations')
                ->cascadeOnDelete();
            $table->string('role', 20);
            $table->longText('content');
            $table->uuid('client_message_id')->nullable()->unique();
            $table->foreignId('reply_to_id')
                ->nullable()
                ->unique()
                ->constrained('ai_messages')
                ->nullOnDelete();
            $table->string('tool_used', 80)->nullable();
            $table->json('tool_data')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};
