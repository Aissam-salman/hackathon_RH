<?php

namespace App\Models;

use App\States\Dossier\DossierState;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Spatie\ModelStates\HasStates;

/**
 * @property DossierState $state
 */
class Dossier extends Model
{
    use HasStates, HasUlids;

    protected $fillable = ['template_version_id', 'requester_id', 'employee_id', 'distributed_by', 'validator_id', 'data'];

    protected function casts(): array
    {
        return [
            'state' => DossierState::class,
            'data' => 'array',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $dossier) {
            $dossier->reference ??= 'RH-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        });
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(TemplateVersion::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }

    public function distributor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'distributed_by');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(DossierAttachment::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(FormReview::class)->latest('decided_at');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(Snapshot::class);
    }

    public function latestSnapshot(): HasOne
    {
        return $this->hasOne(Snapshot::class)->latestOfMany();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(Step::class)->orderBy('position');
    }

    public function auditEvents(): HasMany
    {
        return $this->hasMany(AuditEvent::class)->orderBy('id');
    }
}
