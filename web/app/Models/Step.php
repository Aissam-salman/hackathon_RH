<?php

namespace App\Models;

use App\Enums\StepKind;
use App\Enums\StepStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Step extends Model
{
    protected $fillable = [
        'dossier_id', 'snapshot_id', 'position', 'template_step_id', 'kind', 'role_label',
        'signer_name', 'signer_email', 'status',
    ];

    protected $attributes = ['status' => 'waiting'];

    protected function casts(): array
    {
        return [
            'kind' => StepKind::class,
            'status' => StepStatus::class,
            'invited_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'decided_at' => 'datetime',
            'decision_data' => 'array',
        ];
    }

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(Snapshot::class);
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(SignToken::class);
    }
}
