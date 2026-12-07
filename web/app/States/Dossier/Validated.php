<?php

namespace App\States\Dossier;

class Validated extends DossierState
{
    public static $name = 'validated';

    public function label(): string
    {
        return 'Validé';
    }
}
