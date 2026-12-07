<?php

namespace App\Jobs;

use App\Import\TemplateAnalyzer;
use App\Models\SourceDocument;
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
        SourceDocument::whereKey($this->sourceDocumentId)
            ->whereIn('status', ['pending', 'analyzing'])
            ->update(['status' => 'failed', 'stage' => 'Échec', 'error' => SourceDocument::INTERRUPTED]);
    }

    public function handle(TemplateAnalyzer $analyzer): void
    {
        set_time_limit(900);

        if ($document = SourceDocument::find($this->sourceDocumentId)) {
            $analyzer->analyze($document);
        }
    }
}
