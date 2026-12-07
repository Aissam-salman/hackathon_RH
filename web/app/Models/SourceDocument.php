<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceDocument extends Model
{
    public const INTERRUPTED = 'L\'analyse a été interrompue avant la fin (service redémarré ou indisponible). Relancez-la.';

    /** An analysis that has not reported progress for this long is considered dead. */
    public const STALE_AFTER_SECONDS = 120;

    protected $fillable = ['original_name', 'disk', 'path', 'mime_type', 'size', 'sha256', 'extracted_html', 'uploaded_by', 'status', 'error', 'model', 'analyzed_at',
        'progress', 'stage', 'fields_detected', 'estimated_seconds', 'started_at', 'page_count'];

    protected function casts(): array
    {
        return ['analyzed_at' => 'datetime', 'started_at' => 'datetime'];
    }

    /**
     * Marks analyses whose worker stopped reporting (killed, crashed) as failed, so the
     * page offers a retry instead of a progress bar frozen forever. Running analyses
     * send a heartbeat at least every few seconds.
     */
    public static function failStale(): void
    {
        self::query()
            ->where('status', 'analyzing')
            ->where('updated_at', '<', now()->subSeconds(self::STALE_AFTER_SECONDS))
            ->update(['status' => 'failed', 'stage' => 'Échec', 'error' => self::INTERRUPTED]);
    }

    /** Storage path of a rendered page image (1-based). */
    public function pagePath(int $page): string
    {
        return "source-documents/pages/{$this->id}-{$page}.png";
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
