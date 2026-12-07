<?php

namespace App\Notifications;

use App\Enums\StepKind;
use App\Models\Step;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Personal signing link. Opening it never records a decision (CDC 6.2). */
class SignatureRequested extends Notification
{
    public function __construct(public Step $step, private string $plainToken, private CarbonInterface $expiresAt) {}

    public function signUrl(): string
    {
        return route('sign.show', $this->plainToken);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $dossier = $this->step->dossier;
        $action = $this->step->kind === StepKind::Approval ? 'valider' : 'signer';

        return (new MailMessage)
            ->subject("Document à {$action} : {$dossier->templateVersion->template->name}")
            ->greeting("Bonjour {$this->step->signer_name},")
            ->line("Vous êtes invité(e) à {$action} le document « {$dossier->templateVersion->template->name} » ({$dossier->reference}) en tant que {$this->step->role_label}.")
            ->line("Le lien ci-dessous vous permet de consulter le document puis de choisir « Signer » ou « Refuser ». L'ouverture du lien seule n'enregistre aucune décision.")
            ->action('Consulter le document', $this->signUrl())
            ->line('Ce lien est personnel et expire le '.$this->expiresAt->copy()->timezone('Europe/Paris')->format('d/m/Y à H:i').'. Ne le transférez pas.');
    }
}
