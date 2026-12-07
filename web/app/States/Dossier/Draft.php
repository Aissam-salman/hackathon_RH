<?php

namespace App\States\Dossier;

class Draft extends DossierState
{
    public static $name = 'draft';

    public function label(): string
    {
        return 'Brouillon';
    }
}
