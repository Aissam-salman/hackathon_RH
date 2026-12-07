<?php

namespace App\States\Dossier;

class PendingValidation extends DossierState
{
    public static $name = 'pending_validation';

    public function label(): string
    {
        return 'En attente de validation';
    }
}
