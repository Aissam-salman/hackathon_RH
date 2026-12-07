<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only, hash-chained audit entry. Write through App\Audit\AuditLog only.
 */
class AuditEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit events are append-only.'));
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    /** Fields covered by the hash, in a fixed shape. */
    public function hashedContent(): array
    {
        return [
            'prev_hash' => $this->prev_hash,
            'dossier_id' => $this->dossier_id,
            'event' => $this->event,
            'actor_type' => $this->actor_type,
            'actor_id' => $this->actor_id,
            'actor_label' => $this->actor_label,
            'payload' => $this->payload,
            'occurred_at' => $this->occurred_at,
        ];
    }
}
