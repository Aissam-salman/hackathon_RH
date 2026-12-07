<?php

namespace Tests\Feature\Domain;

use App\Audit\AuditLog;
use App\Enums\StepKind;
use App\Enums\TemplateVersionStatus;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\SignToken;
use App\Models\Snapshot;
use App\Models\Step;
use App\Models\TemplateVersion;
use App\Models\User;
use App\States\Dossier\Completed;
use App\States\Dossier\Draft;
use App\States\Dossier\PendingValidation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Spatie\ModelStates\Exceptions\TransitionNotFound;
use Tests\TestCase;

class DomainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $requester;

    private TemplateVersion $version;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('email', 'admin1@hackrh.local')->first();
        $this->requester = User::where('email', 'salarie1@hackrh.local')->first();
        $this->version = FormTemplate::where('slug', 'rh1-demande-recrutement')->first()->publishedVersion;
    }

    private function makeDossier(): Dossier
    {
        return Dossier::create([
            'template_version_id' => $this->version->id,
            'requester_id' => $this->requester->id,
            'data' => ['job_title' => 'Dev'],
        ]);
    }

    private function makeStep(): Step
    {
        return $this->makeDossier()->steps()->create([
            'position' => 1,
            'kind' => StepKind::Signature,
            'role_label' => 'DRH',
            'signer_name' => 'Franck FANGUEIRO',
            'signer_email' => 'drh1@hackrh.local',
        ]);
    }

    public function test_published_versions_are_frozen(): void
    {
        $this->version->schema = ['changed' => true];

        $this->expectException(LogicException::class);
        $this->version->save();
    }

    public function test_existing_dossiers_keep_their_version_when_a_new_one_is_published(): void
    {
        $dossier = $this->makeDossier();

        $draft = $this->version->duplicateAsDraft($this->admin);
        $workflow = $draft->workflow;
        $workflow['steps'][2]['signer']['email'] = 'new-drh@hackrh.local';
        $draft->update(['workflow' => $workflow]);
        $draft->publish($this->admin);

        $old = $this->version->fresh();
        $this->assertSame(TemplateVersionStatus::Archived, $old->status);
        $this->assertSame('drh1@hackrh.local', $old->workflow['steps'][2]['signer']['email']);
        $this->assertSame($old->id, $dossier->fresh()->template_version_id);
        $this->assertSame($draft->id, FormTemplate::where('slug', 'rh1-demande-recrutement')->first()->publishedVersion->id);
    }

    public function test_dossier_starts_as_draft_and_only_allows_declared_transitions(): void
    {
        $dossier = $this->makeDossier();
        $this->assertInstanceOf(Draft::class, $dossier->state);

        $dossier->state->transitionTo(PendingValidation::class);
        $this->assertInstanceOf(PendingValidation::class, $dossier->fresh()->state);

        $this->expectException(TransitionNotFound::class);
        $dossier->fresh()->state->transitionTo(Completed::class);
    }

    public function test_snapshot_tampering_is_detected(): void
    {
        $snapshot = Snapshot::create(['dossier_id' => $this->makeDossier()->id, 'content' => ['data' => ['b' => 2, 'a' => 1]]]);
        $this->assertTrue($snapshot->fresh()->isIntact());

        DB::table('snapshots')->where('id', $snapshot->id)->update(['content' => json_encode(['data' => ['a' => 1, 'b' => 3]])]);
        $this->assertFalse($snapshot->fresh()->isIntact());
    }

    public function test_audit_chain_is_verifiable_and_tampering_is_detected(): void
    {
        $dossier = $this->makeDossier();
        AuditLog::record('dossier.created', $dossier, $this->requester, ['reference' => $dossier->reference]);
        $middle = AuditLog::record('dossier.submitted', $dossier, $this->requester);
        AuditLog::record('step.signed', $dossier, ['type' => 'signer', 'label' => 'drh1@hackrh.local']);

        $this->assertNull(AuditLog::firstBrokenEntry());

        try {
            $middle->delete();
            $this->fail('Audit events must not be deletable.');
        } catch (LogicException) {
        }

        DB::table('audit_events')->where('id', $middle->id)->update(['event' => 'dossier.cancelled']);
        $this->assertSame($middle->id, AuditLog::firstBrokenEntry());
    }

    public function test_tokens_are_single_use_and_only_their_hash_is_stored(): void
    {
        $plain = SignToken::issue($this->makeStep(), now()->addDays(7));

        $this->assertFalse(SignToken::where('token_hash', $plain)->exists());

        $token = SignToken::findUsable($plain);
        $this->assertNotNull($token);
        $this->assertTrue($token->consume());
        $this->assertFalse($token->consume());
        $this->assertNull(SignToken::findUsable($plain));
    }

    public function test_expired_tokens_are_rejected_and_reissue_revokes_previous_ones(): void
    {
        $step = $this->makeStep();

        $this->assertNull(SignToken::findUsable(SignToken::issue($step, now()->subMinute())));

        $first = SignToken::issue($step, now()->addDay());
        $second = SignToken::issue($step, now()->addDay());

        $this->assertNull(SignToken::findUsable($first));
        $this->assertNotNull(SignToken::findUsable($second));
    }
}
