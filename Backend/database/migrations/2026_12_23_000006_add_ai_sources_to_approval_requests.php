<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->foreignId('source_conversation_id')->nullable()
                ->after('source_recommendation_id')
                ->constrained('ai_conversations')->nullOnDelete();
            $table->foreignId('source_message_id')->nullable()
                ->after('source_conversation_id')
                ->constrained('ai_messages')->nullOnDelete();
            $table->unique('source_message_id', 'apr_msg_uq');
        });
    }

    public function down(): void
    {
        Schema::table('approval_requests', function (Blueprint $table) {
            $table->dropUnique('apr_msg_uq');
            $table->dropConstrainedForeignId('source_message_id');
            $table->dropConstrainedForeignId('source_conversation_id');
        });
    }
};
