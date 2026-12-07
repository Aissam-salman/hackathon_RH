<?php

namespace App\States\Dossier;

class Completed extends DossierState
{
    public static $name = 'completed';

    public function label(): string
    {
        return 'Signé / terminé';
    }

    public function isFinal(): bool
    {
        return true;
    }
}
