<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceDocument extends Model
{
    protected $fillable = ['original_name', 'disk', 'path', 'mime_type', 'size', 'sha256', 'extracted_html', 'uploaded_by', 'status', 'error', 'model', 'analyzed_at',
        'progress', 'stage', 'fields_detected', 'estimated_seconds', 'started_at'];

    protected function casts(): array
    {
        return ['analyzed_at' => 'datetime', 'started_at' => 'datetime'];
    }

    /** Draft versions proposed from this document (one per detected form). */
    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class);
    }

    protected $hidden = ['extracted_html'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
