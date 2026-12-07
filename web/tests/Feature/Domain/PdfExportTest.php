<?php

namespace Tests\Feature\Domain;

use App\Models\Contact;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\User;
use App\Notifications\SignatureRequested;
use App\Pdf\DossierPdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PdfExportTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        config(['services.gotenberg.url' => 'http://gotenberg:3000']);
        Http::fake(['gotenberg:3000/*' => Http::response('%PDF-1.7 fake', 200, ['Content-Type' => 'application/pdf'])]);
        $this->hr = User::where('email', 'rh1@hackrh.local')->first();
    }

    /** HR fills in and validates RH1; the director, DRH and DAF then sign. */
    private function dossier(bool $complete = true): Dossier
    {
        $this->actingAs($this->hr)->post(route('dossiers.store', FormTemplate::where('slug', 'rh1-demande-recrutement')->first()));
        $dossier = Dossier::latest('created_at')->first();
        $this->post(route('dossiers.submit', $dossier), [
            'validate_now' => true,
            'designations' => ['director' => Contact::where('email', 'directeur1@hackrh.local')->value('id')],
            'data' => [
                'request_date' => '2026-12-07', 'job_title' => 'Développeur full stack', 'department' => 'IT', 'manager' => 'Jane Doe',
                'location' => 'Lille', 'is_new_position' => false, 'is_replacement' => false, 'contract_type' => 'cdi',
                'start_date' => '2027-01-15', 'status' => 'cadre', 'missions' => 'Coder.', 'fixed_salary' => 45000, 'requester_name' => 'RH',
            ],
        ])->assertSessionHasNoErrors();

        if ($complete) {
            foreach (['directeur1@hackrh.local', 'drh1@hackrh.local', 'daf1@hackrh.local'] as $email) {
                $link = Notification::sent(new AnonymousNotifiable, SignatureRequested::class)
                    ->filter(fn ($n) => $n->step->signer_email === $email)->last()->signUrl();
                $this->post($link, ['decision' => 'sign'] + ($email === 'daf1@hackrh.local' ? ['answers' => ['budgeted' => true]] : []));
            }
        }

        return $dossier->fresh();
    }

    public function test_the_signed_dossier_downloads_as_a_pdf(): void
    {
        $dossier = $this->dossier();

        $this->actingAs($this->hr)->get(route('dossiers.pdf', $dossier))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$dossier->reference.'.pdf"');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/forms/chromium/convert/html'));
        $this->assertTrue($dossier->auditEvents()->where('event', 'dossier.pdf_exported')->exists());
    }

    public function test_the_pdf_shows_the_validated_answers_signatures_and_fingerprint(): void
    {
        $dossier = $this->dossier();
        // French number formatting uses (narrow) no-break spaces as thousands separators.
        $html = str_replace(["\u{202F}", "\u{00A0}"], ' ', html_entity_decode(app(DossierPdf::class)->html($dossier)));

        foreach (['Développeur full stack', '45 000,00', 'CDI', 'Prévu au budget', 'complété par DAF à la signature', 'Christophe MAISONNEUVE', 'Franck FANGUEIRO', 'document intact', $dossier->latestSnapshot->sha256] as $expected) {
            $this->assertStringContainsString($expected, $html, "PDF HTML should contain {$expected}");
        }
        // Hidden conditional fields are not printed.
        $this->assertStringNotContainsString('Nom de la personne remplacée', $html);
    }

    public function test_the_pdf_is_only_available_once_signed_and_to_authorized_people(): void
    {
        $inProgress = $this->dossier(complete: false);
        $this->actingAs($this->hr)->get(route('dossiers.pdf', $inProgress))->assertSessionHasErrors('pdf');

        $done = $this->dossier();
        $this->actingAs(User::where('email', 'salarie2@hackrh.local')->first())->get(route('dossiers.pdf', $done))->assertForbidden();
    }

    public function test_the_history_lists_fully_signed_forms_only(): void
    {
        $this->dossier(complete: false);
        $done = $this->dossier();

        $this->actingAs($this->hr)->get(route('dossiers.history'))->assertInertia(fn ($page) => $page
            ->component('dossiers/history')
            ->has('dossiers', 1)
            ->where('dossiers.0.id', $done->id)
            ->where('dossiers.0.signers', ['RH 1', 'Directeur 1', 'Franck FANGUEIRO', 'Christophe MAISONNEUVE']));

        $this->actingAs(User::where('email', 'salarie2@hackrh.local')->first())
            ->get(route('dossiers.history'))
            ->assertInertia(fn ($page) => $page->has('dossiers', 0));
    }
}
