<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalRequest extends Model
{
    protected $fillable = [
        'user_id',
        'product_id',
        'source_recommendation_id',
        'source_conversation_id',
        'source_message_id',
        'product_name',
        'action_type',
        'target_field',
        'current_value',
        'proposed_value',
        'reason',
        'status',
        'decision_note',
        'approved_at',
        'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'current_value' => 'decimal:2',
            'proposed_value' => 'decimal:2',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sourceRecommendation(): BelongsTo
    {
        return $this->belongsTo(BusinessRecommendation::class, 'source_recommendation_id');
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
