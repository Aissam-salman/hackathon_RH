<?php

namespace App\Notifications;

use App\Models\Dossier;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DossierCompleted extends Notification
{
    public function __construct(public Dossier $dossier) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Dossier signé : {$this->dossier->reference}")
            ->greeting('Bonjour,')
            ->line("Toutes les signatures de « {$this->dossier->templateVersion->template->name} » ont été recueillies.")
            ->action('Voir le dossier', route('dossiers.show', $this->dossier));
    }
}
