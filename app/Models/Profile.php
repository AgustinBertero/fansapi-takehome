<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;

class Profile extends Model
{
    use HasFactory;
    use Searchable;

    protected $fillable = [
        'username',
        'upstream_id',
        'name',
        'display_name',
        'avatar_url',
        'about',
        'likes',
        'revision',
        'payload',
        'last_attempt_at',
        'last_attempt_status',
        'last_attempt_error',
        'last_success_at',
        'failure_count',
        'next_refresh_at',
    ];

    protected function casts(): array
    {
        return [
            'upstream_id' => 'integer',
            'likes' => 'integer',
            'revision' => 'integer',
            'payload' => 'array',
            'failure_count' => 'integer',
            'last_attempt_at' => 'datetime',
            'last_success_at' => 'datetime',
            'next_refresh_at' => 'datetime',
        ];
    }

    public function refreshAttempts(): HasMany
    {
        return $this->hasMany(ProfileRefreshAttempt::class)->orderBy('id');
    }

    /**
     * > 100,000 likes => 24h; <= 100,000 (including exactly 100,000) => 72h.
     */
    public static function intervalHours(?int $likes): int
    {
        $threshold = (int) config('refresh.cadence.high_likes_threshold', 100000);

        return ($likes !== null && $likes > $threshold)
            ? (int) config('refresh.cadence.high_likes_hours', 24)
            : (int) config('refresh.cadence.default_hours', 72);
    }

    public function refreshIntervalHours(): int
    {
        return static::intervalHours($this->likes);
    }

    public function nextRefreshAtFrom(Carbon $at, ?int $likes = null): Carbon
    {
        return $at->copy()->addHours(static::intervalHours($likes ?? $this->likes));
    }

    public function searchableAs(): string
    {
        return 'profiles';
    }

    public function toSearchableArray(): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'name' => $this->name,
            'display_name' => $this->display_name,
            'about' => $this->about,
        ];
    }
}
