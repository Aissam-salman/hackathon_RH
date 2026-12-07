<?php

namespace App\Http\Controllers\Signing;

use App\Enums\StepStatus;
use App\Forms\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\DossierAttachment;
use App\Models\SignToken;
use App\Models\Step;
use App\Signing\Circuit;
use App\States\Dossier\PendingSignature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Public signing page reached from the email link. No account required (CDC 6.2).
 * GET only displays; a decision requires an explicit POST, so link scanners cannot sign.
 */
class SignController extends Controller
{
    public function show(string $token): Response|SymfonyResponse
    {
        $step = $this->activeStep($token);

        if (! $step) {
            return $this->unavailable(request());
        }

        $dossier = $step->dossier;
        $snapshot = $step->snapshot;

        return Inertia::render('sign/show', [
            'token' => $token,
            // Questions this signer answers with their decision (e.g. DAF "Prévu au budget").
            'fields' => FormSchema::stepFields($snapshot->content['schema'], $step->template_step_id),
            'step' => [
                'kind' => $step->kind->value,
                'role_label' => $step->role_label,
                'signer_name' => $step->signer_name,
                'position' => $step->position,
                'total' => $dossier->steps()->count(),
            ],
            'previous' => $dossier->steps()->where('position', '<', $step->position)->get()->map(fn (Step $s) => [
                'role_label' => $s->role_label,
                'signer_name' => $s->signer_name,
                'decided_at' => $s->decided_at?->toIso8601String(),
            ]),
            'snapshot' => [
                'sha256' => $snapshot->sha256,
                'dossier' => $snapshot->content['dossier'],
                'schema' => $snapshot->content['schema'],
                'data' => (object) $snapshot->content['data'],
                'validation' => $snapshot->content['validation'],
                'attachments' => collect($snapshot->content['attachments'])->map(fn (array $a) => [
                    ...$a,
                    'url' => route('sign.attachment', [$token, $a['id']]),
                ]),
            ],
        ]);
    }

    public function decide(Request $request, string $token): RedirectResponse|SymfonyResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:sign,refuse'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'answers' => ['nullable', 'array'],
        ]);

        $step = Circuit::decide($token, $validated['decision'] === 'sign', $validated['comment'] ?? null, $validated['answers'] ?? []);

        if (! $step) {
            return $this->unavailable($request);
        }

        return to_route('sign.done')->with('sign_result', [
            'signed' => $step->status === StepStatus::Signed,
            'role_label' => $step->role_label,
            'reference' => $step->dossier->reference,
        ]);
    }

    public function done(Request $request): Response|RedirectResponse
    {
        $result = $request->session()->get('sign_result');

        return $result ? Inertia::render('sign/done', ['result' => $result]) : redirect('/');
    }

    public function attachment(string $token, int $attachment): StreamedResponse
    {
        $step = $this->activeStep($token);
        abort_unless($step, 410);

        $allowed = collect($step->snapshot->content['attachments'])->pluck('id')->contains($attachment);
        abort_unless($allowed, 404);

        $file = DossierAttachment::findOrFail($attachment);

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }

    /** Expired, revoked or already used link. 410 on a direct visit; 200 for Inertia visits so the page renders. */
    private function unavailable(Request $request): SymfonyResponse
    {
        $response = Inertia::render('sign/unavailable')->toResponse($request);

        return $request->header('X-Inertia') ? $response : $response->setStatusCode(410);
    }

    /** The step behind a usable token, if it is still awaiting this signer's decision. */
    private function activeStep(string $token): ?Step
    {
        $step = SignToken::findUsable($token)?->step()->with('dossier', 'snapshot')->first();

        return $step && $step->status === StepStatus::Invited && $step->dossier->state instanceof PendingSignature ? $step : null;
    }
}
