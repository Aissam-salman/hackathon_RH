<?php

namespace App\States\Dossier;

class SignatureRefused extends DossierState
{
    public static $name = 'signature_refused';

    public function label(): string
    {
        return 'Signature refusée';
    }

    public function isFinal(): bool
    {
        return true;
    }
}
