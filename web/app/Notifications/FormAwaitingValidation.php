<?php

namespace App\Notifications;

use App\Models\Dossier;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FormAwaitingValidation extends Notification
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
            ->subject("Formulaire à valider : {$this->dossier->reference}")
            ->greeting('Bonjour,')
            ->line("{$this->dossier->requester->name} a soumis le formulaire « {$this->dossier->templateVersion->template->name} ».")
            ->line("Il attend votre validation avant l'envoi aux signataires.")
            ->action('Examiner le formulaire', route('dossiers.show', $this->dossier));
    }
}
