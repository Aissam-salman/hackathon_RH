<?php

namespace App\States\Dossier;

use App\Models\Dossier;
use Spatie\ModelStates\State;
use Spatie\ModelStates\StateConfig;

/**
 * Dossier lifecycle (CDC 7).
 *
 * @extends State<Dossier>
 */
abstract class DossierState extends State
{
    abstract public function label(): string;

    public function isFinal(): bool
    {
        return false;
    }

    public static function config(): StateConfig
    {
        return parent::config()
            ->default(Draft::class)
            ->allowTransition(Draft::class, PendingValidation::class)
            ->allowTransition(PendingValidation::class, Validated::class)
            ->allowTransition(PendingValidation::class, ValidationRejected::class)
            // Correction flow after a rejected validation is still to be defined (CDC 10).
            ->allowTransition(ValidationRejected::class, Draft::class)
            ->allowTransition(Validated::class, PendingSignature::class)
            ->allowTransition(PendingSignature::class, Completed::class)
            ->allowTransition(PendingSignature::class, SignatureRefused::class)
            ->allowTransition([Draft::class, PendingValidation::class, ValidationRejected::class, Validated::class, PendingSignature::class], Cancelled::class);
    }
}
