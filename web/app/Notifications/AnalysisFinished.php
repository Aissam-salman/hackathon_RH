<?php

namespace App\Notifications;

use App\Models\SourceDocument;
use Illuminate\Notifications\Notification;

/** In-app only: the Word analysis the user started is over (success or failure). */
class AnalysisFinished extends Notification
{
    public function __construct(public SourceDocument $document) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title: string, body: string, url: string} */
    public function toArray(object $notifiable): array
    {
        $ok = $this->document->status === 'done';

        return [
            'title' => $ok ? 'Analyse terminée' : "L'analyse a échoué",
            'body' => $ok ? "« {$this->document->original_name} » est prêt à vérifier." : "« {$this->document->original_name} » : relancez l'analyse.",
            'url' => route('imports.show', $this->document->id),
            'tone' => $ok ? 'success' : 'error',
        ];
    }
}
