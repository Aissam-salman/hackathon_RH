<?php

namespace App\States\Dossier;

class ValidationRejected extends DossierState
{
    public static $name = 'validation_rejected';

    public function label(): string
    {
        return 'Validation refusée';
    }
}
