<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileRefreshAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'profile_id',
        'username',
        'job_id',
        'attempt',
        'outcome',
        'http_status',
        'incoming_revision',
        'incoming_likes',
        'error',
        'duration_ms',
        'wait_seconds',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'http_status' => 'integer',
            'incoming_revision' => 'integer',
            'incoming_likes' => 'integer',
            'duration_ms' => 'integer',
            'wait_seconds' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
