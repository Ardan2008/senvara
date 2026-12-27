<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AIRequestLog extends Model
{
    protected $table = 'ai_request_logs';

    protected $fillable = [
        'request_id',
        'user_id',
        'operation',
        'outcome',
        'http_status',
        'duration_ms',
        'failure_category',
        'provider_http_status',
        'retryable',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'provider_http_status' => 'integer',
            'retryable' => 'boolean',
            'retry_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
