<?php

namespace App\Jobs;

use App\Enums\StepStatus;
use App\Models\SignToken;
use App\Models\Step;
use App\Notifications\SignatureRequested;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Issues a fresh token and emails the signing link. The plaintext token only exists in memory
 * and in the email: it is never stored, queued or logged.
 *
 * A failed send leaves the step active and visible with its error, ready to be resent (CDC 7).
 */
class SendStepInvitation implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $stepId) {}

    public function handle(): void
    {
        $step = Step::with('dossier')->find($this->stepId);

        if (! $step || $step->status !== StepStatus::Invited) {
            return;
        }

        $expiresAt = now()->addHours(config('signing.token_ttl_hours'));
        $token = SignToken::issue($step, $expiresAt);

        try {
            Notification::route('mail', [$step->signer_email => $step->signer_name])
                ->notifyNow(new SignatureRequested($step, $token, $expiresAt));

            $step->forceFill(['last_sent_at' => now(), 'last_send_error' => null])->save();
        } catch (Throwable $e) {
            $step->tokens()->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $step->forceFill(['last_send_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            Log::warning('Signing invitation failed', ['step_id' => $step->id, 'error' => $e->getMessage()]);
        }
    }
}
