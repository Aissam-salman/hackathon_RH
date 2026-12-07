<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourceDocument extends Model
{
    protected $fillable = ['original_name', 'disk', 'path', 'mime_type', 'size', 'sha256', 'extracted_html', 'uploaded_by'];

    protected $hidden = ['extracted_html'];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
