<?php

namespace App\Policies;

use App\Models\Dossier;
use App\Models\User;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingValidation;
use App\States\Dossier\ValidationRejected;

/**
 * Access is restricted per role and per dossier (CDC 8). Signers have no account:
 * they only reach their own step through a tokenized link.
 */
class DossierPolicy
{
    public function view(User $user, Dossier $dossier): bool
    {
        return in_array($user->id, [$dossier->requester_id, $dossier->employee_id, $dossier->validator_id, $dossier->distributed_by], true)
            || $user->hasAnyRole(['admin', 'rh']);
    }

    /** Only the requester edits, and only while the dossier is a draft. */
    public function update(User $user, Dossier $dossier): bool
    {
        return $dossier->requester_id === $user->id && $dossier->state instanceof Draft;
    }

    /** The assigned validator approves or rejects before any signature request (CDC 5.2). */
    public function review(User $user, Dossier $dossier): bool
    {
        return $dossier->validator_id === $user->id && $dossier->state instanceof PendingValidation;
    }

    /** HR can start a dossier on behalf of an employee and send forms to employees. */
    public function actForOthers(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'rh']);
    }

    /** After a rejected validation the requester may correct and resubmit (process to be confirmed, CDC 10). */
    public function reopen(User $user, Dossier $dossier): bool
    {
        return $dossier->requester_id === $user->id && $dossier->state instanceof ValidationRejected;
    }

    /** Cancel, resend links: HR and admins (exact rights to be confirmed, CDC 7). */
    public function manage(User $user, Dossier $dossier): bool
    {
        return $user->hasAnyRole(['admin', 'rh']) && ! $dossier->state->isFinal();
    }
}
