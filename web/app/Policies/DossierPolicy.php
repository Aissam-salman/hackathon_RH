<?php

namespace App\Policies;

use App\Models\Dossier;
use App\Models\User;
use App\States\Dossier\Draft;

/**
 * Access is restricted per role and per dossier (CDC 8).
 */
class DossierPolicy
{
    public function view(User $user, Dossier $dossier): bool
    {
        return $dossier->requester_id === $user->id
            || $dossier->validator_id === $user->id
            || $user->hasAnyRole(['admin', 'rh']);
    }

    /** Only the requester edits, and only while the dossier is a draft. */
    public function update(User $user, Dossier $dossier): bool
    {
        return $dossier->requester_id === $user->id && $dossier->state instanceof Draft;
    }
}
