<?php

namespace App\Notifications;

use App\Models\Dossier;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FormToFill extends Notification
{
    public function __construct(public Dossier $dossier, public User $sender) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Formulaire à remplir : {$this->dossier->templateVersion->template->name}")
            ->greeting("Bonjour {$notifiable->name},")
            ->line("{$this->sender->name} (RH) vous demande de remplir le formulaire « {$this->dossier->templateVersion->template->name} ».")
            ->line('Vous pouvez enregistrer un brouillon et le reprendre plus tard avant de le soumettre.')
            ->action('Remplir le formulaire', route('dossiers.edit', $this->dossier));
    }

    /** In-app notification (bell). @return array{title: string, body: string, url: string, tone: string} */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Formulaire à remplir',
            'body' => "{$this->sender->name} vous demande de remplir « {$this->dossier->templateVersion->template->name} ».",
            'url' => route('dossiers.edit', $this->dossier),
            'tone' => 'action',
        ];
    }
}
