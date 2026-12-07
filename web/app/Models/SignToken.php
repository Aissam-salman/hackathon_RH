<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-step, single-use, expiring signing token (CDC 6.3). Only its SHA-256 is stored.
 */
class SignToken extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['step_id', 'token_hash', 'expires_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Issues a new token for the step, revoking previous ones. Returns the plaintext (to put in the email only).
     */
    public static function issue(Step $step, DateTimeInterface $expiresAt): string
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $step->tokens()->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        self::create([
            'step_id' => $step->id,
            'token_hash' => self::hashOf($plain),
            'expires_at' => $expiresAt,
        ]);

        return $plain;
    }

    public static function hashOf(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** Token usable for a decision: not expired, not revoked, not used. */
    public static function findUsable(string $plain): ?self
    {
        return self::query()->usable()->where('token_hash', self::hashOf($plain))->first();
    }

    public function usable(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    /**
     * Atomically consumes the token. Returns false if it was already used, revoked or expired,
     * so concurrent or replayed requests cannot produce a second decision.
     */
    public function consume(): bool
    {
        $affected = self::query()->usable()->whereKey($this->getKey())->update(['used_at' => now()]);

        return $affected === 1;
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(Step::class);
    }
}
