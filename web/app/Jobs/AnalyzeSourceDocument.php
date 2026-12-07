<?php

namespace App\Jobs;

use App\Import\TemplateAnalyzer;
use App\Models\SourceDocument;
use App\Notifications\AnalysisFinished;
use App\Support\SafeNotify;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class AnalyzeSourceDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public int $sourceDocumentId) {}

    /** Worker killed, timeout or crash: never leave the import "in progress" forever. */
    public function failed(?Throwable $e): void
    {
        $stopped = SourceDocument::whereKey($this->sourceDocumentId)
            ->whereIn('status', ['pending', 'analyzing'])
            ->update(['status' => 'failed', 'stage' => 'Échec', 'error' => SourceDocument::INTERRUPTED]);
        // Only announce a failure this call caused: a finished analysis was already announced.
        if ($stopped > 0) {
            self::notify(SourceDocument::find($this->sourceDocumentId));
        }
    }

    public function handle(TemplateAnalyzer $analyzer): void
    {
        set_time_limit(900);

        if ($document = SourceDocument::find($this->sourceDocumentId)) {
            $analyzer->analyze($document);
            self::notify($document->fresh());
        }
    }

    /** Tell the uploader the analysis is over, so they need not watch the page. */
    private static function notify(?SourceDocument $document): void
    {
        if ($document?->uploader && in_array($document->status, ['done', 'failed'], true)) {
            SafeNotify::send($document->uploader, new AnalysisFinished($document));
        }
    }
}
