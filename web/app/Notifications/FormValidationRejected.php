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
        return ['mail', 'database'];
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

    /** In-app notification (bell). @return array{title: string, body: string, url: string, tone: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Formulaire refusé',
            'body' => "« {$this->dossier->templateVersion->template->name} » est à corriger.",
            'url' => route('dossiers.show', $this->dossier),
            'tone' => 'error',
        ];
    }
}
