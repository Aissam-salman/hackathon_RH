<?php

namespace App\States\Dossier;

class PendingSignature extends DossierState
{
    public static $name = 'pending_signature';

    public function label(): string
    {
        return 'En attente de signature';
    }
}
