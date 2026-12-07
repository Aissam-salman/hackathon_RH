<?php

namespace App\Notifications;

use App\Models\Dossier;
use App\Models\Step;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SignatureRefused extends Notification
{
    public function __construct(public Dossier $dossier, public Step $step) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Signature refusée : {$this->dossier->reference}")
            ->greeting('Bonjour,')
            ->line("{$this->step->signer_name} ({$this->step->role_label}) a refusé de signer « {$this->dossier->templateVersion->template->name} ». Le circuit est arrêté.");

        if ($this->step->decision_comment) {
            $mail->line("Motif : {$this->step->decision_comment}");
        }

        return $mail->action('Voir le dossier', route('dossiers.show', $this->dossier));
    }

    /** In-app notification (bell). @return array{title: string, body: string, url: string, tone: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Signature refusée',
            'body' => "« {$this->dossier->templateVersion->template->name} » : {$this->step->signer_name} a refusé de signer.",
            'url' => route('dossiers.show', $this->dossier),
            'tone' => 'error',
        ];
    }
}
