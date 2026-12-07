<?php

namespace App\Notifications;

use App\Models\Dossier;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FormValidationRejected extends Notification
{
    public function __construct(public Dossier $dossier, public ?string $comment) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("Formulaire refusé à la validation : {$this->dossier->reference}")
            ->greeting('Bonjour,')
            ->line("Votre formulaire « {$this->dossier->templateVersion->template->name} » n'a pas été validé. Aucune signature n'a été demandée.");

        if ($this->comment) {
            $mail->line("Motif : {$this->comment}");
        }

        return $mail->action('Voir le dossier', route('dossiers.show', $this->dossier));
    }
}
