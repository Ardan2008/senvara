<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessRecommendation extends Model
{
    protected $fillable = [
        'user_id',
        'source_conversation_id',
        'source_message_id',
        'recommendation_type',
        'title',
        'description',
        'reasoning',
        'priority',
        'status',
        'supporting_data',
        'data_snapshot_at',
        'reviewed_at',
        'dismissed_at',
        'finding_hash',
    ];

    protected function casts(): array
    {
        return [
            'supporting_data' => 'array',
            'data_snapshot_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'dismissed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceConversation(): BelongsTo
    {
        return $this->belongsTo(AIConversation::class, 'source_conversation_id');
    }

    public function sourceMessage(): BelongsTo
    {
        return $this->belongsTo(AIMessage::class, 'source_message_id');
    }
}
