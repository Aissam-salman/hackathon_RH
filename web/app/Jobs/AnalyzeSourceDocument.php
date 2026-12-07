<?php

namespace App\Jobs;

use App\Import\TemplateAnalyzer;
use App\Models\SourceDocument;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeSourceDocument implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(public int $sourceDocumentId) {}

    public function handle(TemplateAnalyzer $analyzer): void
    {
        set_time_limit(300);

        if ($document = SourceDocument::find($this->sourceDocumentId)) {
            $analyzer->analyze($document);
        }
    }
}
