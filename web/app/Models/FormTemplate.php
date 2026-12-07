<?php

namespace App\Models;

use App\Enums\TemplateVersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormTemplate extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'self_service', 'created_by'];

    protected function casts(): array
    {
        return ['self_service' => 'boolean', 'shelved_at' => 'datetime'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class)->orderBy('number');
    }

    /** The version new dossiers are created from. */
    public function publishedVersion(): HasOne
    {
        return $this->hasOne(TemplateVersion::class)
            ->where('status', TemplateVersionStatus::Published)
            ->latestOfMany('number');
    }

    /** Dossiers created from any version of this template. */
    public function dossiers(): HasManyThrough
    {
        return $this->hasManyThrough(Dossier::class, TemplateVersion::class);
    }

    public function nextVersionNumber(): int
    {
        return (int) $this->versions()->max('number') + 1;
    }
}
