<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DossierAttachment extends Model
{
    protected $fillable = ['dossier_id', 'field_id', 'original_name', 'disk', 'path', 'mime_type', 'size', 'sha256'];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }
}
