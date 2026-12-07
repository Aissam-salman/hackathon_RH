<?php

namespace App\States\Dossier;

class Cancelled extends DossierState
{
    public static $name = 'cancelled';

    public function label(): string
    {
        return 'Annulé';
    }

    public function isFinal(): bool
    {
        return true;
    }
}
