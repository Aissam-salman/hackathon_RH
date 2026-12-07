<?php

namespace App\Models;

use App\Support\Canonical;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Frozen copy of the validated dossier. Immutable; its hash lets anyone detect tampering (CDC 6.3).
 */
class Snapshot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['dossier_id', 'content'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $snapshot) {
            $snapshot->sha256 = Canonical::hash($snapshot->content);
        });

        static::updating(fn () => throw new LogicException('Snapshots are immutable.'));
        static::deleting(fn () => throw new LogicException('Snapshots are immutable.'));
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function isIntact(): bool
    {
        return hash_equals($this->sha256, Canonical::hash($this->content));
    }
}
