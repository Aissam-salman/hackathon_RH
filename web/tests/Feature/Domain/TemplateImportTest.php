<?php

namespace Tests\Feature\Domain;

use App\Enums\TemplateVersionStatus;
use App\Forms\FormSchema;
use App\Import\DocumentRenderer;
use App\Import\DocxExtractor;
use App\Import\InvalidDocument;
use App\Import\OpenRouterClient;
use App\Import\ProposalNormalizer;
use App\Jobs\AnalyzeSourceDocument;
use App\Models\Contact;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\TemplateVersion;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TemplateImportTest extends TestCase
{
    use RefreshDatabase;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
        config(['services.openrouter.key' => 'test-key', 'services.openrouter.model' => 'test/model']);
        $this->hr = User::where('email', 'rh1@hackrh.local')->first();
    }

    private function fixture(string $name): string
    {
        return base_path("tests/fixtures/docx/{$name}");
    }

    private function upload(string $name): UploadedFile
    {
        return new UploadedFile($this->fixture($name), $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
    }

    /** A plausible LLM answer for the training document: two forms, one invented and one literal email. */
    private function proposal(): array
    {
        $field = fn (array $f) => array_merge([
            'help' => null, 'options' => [], 'multiple' => null, 'columns' => [], 'rows' => [], 'visible_if' => null,
            'certainty' => 'inferred', 'source' => '…', 'required' => 'unknown',
        ], $f);

        return ['forms' => [
            [
                'title' => 'Rh9 – Demande de formation',
                'sections' => [['id' => 'demande', 'title' => 'Demande', 'fields' => [
                    $field(['id' => 'nom', 'label' => 'NOM/Prénom', 'type' => 'text', 'required' => 'required']),
                    $field(['id' => 'dispositif', 'label' => 'Dispositif', 'type' => 'choice', 'options' => [['value' => 'cpf', 'label' => 'CPF'], ['value' => 'autre', 'label' => 'Autre']]]),
                    $field(['id' => 'autre', 'label' => 'Autre dispositif', 'type' => 'text', 'visible_if' => ['field' => 'dispositif', 'op' => 'eq', 'value' => 'autre', 'values' => []]]),
                    $field(['id' => 'ghost', 'label' => 'Fantôme', 'type' => 'text', 'visible_if' => ['field' => 'nope', 'op' => 'filled', 'value' => null, 'values' => []]]),
                ]]],
                'steps' => [
                    ['id' => 'salarie', 'kind' => 'signature', 'role_label' => 'Salarié', 'signer_source' => 'employee', 'signer_name' => null, 'signer_email' => null, 'certainty' => 'explicit', 'source' => 'SIGNATURE DU SALARIE'],
                    ['id' => 'drh', 'kind' => 'signature', 'role_label' => 'DRH', 'signer_source' => 'preset', 'signer_name' => 'Franck FANGUEIRO', 'signer_email' => 'franck.fangueiro@stelogy.com', 'certainty' => 'explicit', 'source' => 'Validation DRH Franck FANGUEIRO'],
                    ['id' => 'manager', 'kind' => null, 'role_label' => 'Responsable hiérarchique', 'signer_source' => 'designate', 'signer_name' => null, 'signer_email' => null, 'certainty' => 'uncertain', 'source' => 'Favorable ?'],
                ],
                'notes' => ['Deux formulaires détectés.'],
            ],
            [
                'title' => 'Rh10 – Evaluation de la formation',
                'sections' => [['id' => 'eval', 'title' => 'Évaluation', 'fields' => [
                    $field(['id' => 'grille', 'label' => 'Appréciations', 'type' => 'table', 'rows' => ['Accueil', 'Salle'],
                        'columns' => [['id' => 'note', 'label' => 'Note', 'type' => 'choice', 'multiple' => false, 'options' => [['value' => '1', 'label' => 'Très insatisfait'], ['value' => '4', 'label' => 'Très satisfait']]]]]),
                ]]],
                'steps' => [],
                'notes' => [],
            ],
        ]];
    }

    /** Answers like a model would: one form per call, matching the chunk it was given. */
    private function fakeLlm(): void
    {
        Http::fake(['openrouter.ai/*' => fn ($request) => $this->llmAnswer($request)]);
    }

    private function llmAnswer($request)
    {
        $forms = $this->proposal()['forms'];
        $content = $request['messages'][1]['content'];
        $text = is_array($content) ? $content[0]['text'] : $content; // text + screenshots when pages are rendered
        $form = str_contains($text, 'UNIQUEMENT le formulaire « Rh10') ? $forms[1] : $forms[0];

        return Http::response(['choices' => [['message' => ['content' => json_encode(['forms' => [$form]])]]]]);
    }

    public function test_extracts_the_four_reference_documents(): void
    {
        $extractor = new DocxExtractor;

        $rh1 = $extractor->extract($this->fixture('Rh1  Formulaire interne - demande de recrutement STELOGY.docx'));
        $this->assertStringContainsString('Remplacement : | ☐ Oui ☐ Non', $rh1);
        $this->assertStringContainsString('Si oui, indiquer le nom de la personne remplacée', $rh1);
        $this->assertStringContainsString('Validation DRH / Franck FANGUEIRO', $rh1);
        $this->assertSame(1, substr_count($rh1, 'Rh1 - Formulaire interne'), 'Text boxes must not be duplicated.');

        $rh10 = $extractor->extract($this->fixture('Rh10 - Demande de formation.docx'));
        $this->assertStringContainsString('Rh9 – Demande de Formation', $rh10);
        $this->assertStringContainsString('Rh10 – Evaluation de la formation', $rh10);
        $this->assertStringContainsString('[zone de saisie]', $rh10);

        $rh2 = $extractor->extract($this->fixture('Rh2 - Compte Rendu d_entretien recrutement.docx'));
        $this->assertStringContainsString('(fusionnée avec la cellule au-dessus)', $rh2);

        $rh8 = $extractor->extract($this->fixture('Rh8 - Formulaire Modification de situation.docx'));
        $this->assertStringContainsString('Télétravail (max 2 jours)', $rh8);
    }

    public function test_rejects_a_file_that_is_not_a_word_document(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, 'not a zip');

        $this->expectException(InvalidDocument::class);
        (new DocxExtractor)->extract($path);
    }

    public function test_import_creates_one_unconfirmed_draft_per_detected_form(): void
    {
        Contact::query()->delete(); // no role directory: only the document can provide addresses
        $this->fakeLlm();

        $this->actingAs($this->hr)
            ->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')])
            ->assertRedirect();

        $document = SourceDocument::first();
        $this->assertSame('done', $document->status);
        $this->assertSame('test/model', $document->model);

        $versions = TemplateVersion::where('source_document_id', $document->id)->get();
        $this->assertCount(2, $versions);
        $this->assertTrue($versions->every(fn ($v) => $v->status === TemplateVersionStatus::Draft));

        $request = $versions->firstWhere(fn ($v) => str_contains($v->schema['title'], 'Demande'));
        $steps = $request->workflow['steps'];

        // The invented address is dropped; nothing is confirmed; undetermined points block publication.
        $this->assertNull($steps[1]['signer']['email']);
        $this->assertContains('Adresse « franck.fangueiro@stelogy.com » proposée pour DRH écartée : elle ne figure pas dans le document.', $request->analysis['notes']);
        $this->assertFalse(collect($steps)->contains('confirmed', true));
        $this->assertNotEmpty($request->publicationBlockers());

        $fields = collect($request->schema['sections'][0]['fields'])->keyBy('id');
        $this->assertEquals(['field' => 'dispositif', 'op' => 'eq', 'value' => 'autre'], $fields['autre']['visible_if']);
        $this->assertArrayNotHasKey('visible_if', $fields['ghost']);

        // The two forms of the document are analysed in two separate calls.
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request['messages'][1]['content'], 'UNIQUEMENT le formulaire « Rh9')
            && ! str_contains($request['messages'][1]['content'], 'Evaluation de la formation')
            && $request['response_format']['type'] === 'json_schema');
    }

    public function test_splits_multi_form_documents_before_analysis(): void
    {
        $extractor = new DocxExtractor;

        $chunks = DocxExtractor::splitForms($extractor->extract($this->fixture('Rh10 - Demande de formation.docx')));
        $this->assertSame(['Rh9 – Demande de Formation', 'Rh10 – Evaluation de la formation'], array_column($chunks, 'title'));
        $this->assertStringNotContainsString('Evaluation', $chunks[0]['text']);
        $this->assertStringContainsString('Type de formation', $chunks[1]['text']);

        $this->assertCount(1, DocxExtractor::splitForms($extractor->extract($this->fixture('Rh1  Formulaire interne - demande de recrutement STELOGY.docx'))));
    }

    public function test_recovers_missing_options_and_maps_conditions_to_them(): void
    {
        $this->assertSame(
            ['CDI', 'CDD', 'Intérim', 'Alternance', 'Stage'],
            array_column(ProposalNormalizer::optionsFromSource('Nature du contrat : | ☐ CDI ☐ CDD – Durée : ☐ Intérim – Durée : / ☐ Alternance ☐ Stage'), 'label'),
        );

        $field = fn (array $f) => array_merge(['help' => null, 'options' => [], 'multiple' => null, 'columns' => [], 'rows' => [], 'visible_if' => null, 'certainty' => 'explicit', 'required' => 'unknown', 'source' => ''], $f);
        $result = (new ProposalNormalizer)->normalize([
            'title' => 'T',
            'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
                $field(['id' => 'contract_type', 'label' => 'Nature du contrat', 'type' => 'choice', 'source' => '☐ CDI ☐ CDD – Durée : ☐ Intérim – Durée :']),
                $field(['id' => 'duration', 'label' => 'Durée', 'type' => 'text', 'visible_if' => ['field' => 'contract_type', 'op' => 'in', 'value' => null, 'values' => ['CDD – Durée :', 'Intérim – Durée :']]]),
            ]]],
            'steps' => [],
            'notes' => [],
        ], 'texte');

        $fields = $result['schema']['sections'][0]['fields'];
        $this->assertSame(['cdi', 'cdd', 'interim'], array_column($fields[0]['options'], 'value'));
        $this->assertSame(['field' => 'contract_type', 'op' => 'in', 'value' => ['cdd', 'interim']], $fields[1]['visible_if']);
    }

    public function test_warns_when_fields_seem_to_be_missing(): void
    {
        $text = implode("\n", array_map(fn ($i) => "  L{$i}: Libellé {$i} | (vide)", range(1, 20)));
        $result = (new ProposalNormalizer)->normalize([
            'title' => 'T',
            'sections' => [['id' => 's', 'title' => 'S', 'fields' => [[
                'id' => 'a', 'label' => 'A', 'type' => 'text', 'required' => 'unknown', 'certainty' => 'explicit', 'source' => '',
                'help' => null, 'options' => [], 'multiple' => null, 'columns' => [], 'rows' => [], 'visible_if' => null,
            ]]]],
            'steps' => [],
            'notes' => [],
        ], $text);

        $this->assertStringContainsString('vérifiez qu\'aucun champ ne manque', implode(' ', $result['notes']));
    }

    public function test_an_email_written_in_the_document_is_kept(): void
    {
        Contact::query()->delete();
        $proposal = $this->proposal();
        $proposal['forms'][0]['steps'][1]['signer_email'] = 'rh@stelogy.com';
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['forms' => [$proposal['forms'][0]]])]]]])]);

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh1  Formulaire interne - demande de recrutement STELOGY.docx')]);

        $this->assertSame('rh@stelogy.com', TemplateVersion::latest('id')->first()->workflow['steps'][1]['signer']['email']);
    }

    public function test_a_failed_analysis_keeps_the_document_and_can_be_retried(): void
    {
        $calls = 0;
        Http::fake(['openrouter.ai/*' => function ($request) use (&$calls) {
            return ++$calls === 1 ? Http::response(['error' => ['message' => 'Rate limited']], 429) : $this->llmAnswer($request);
        }]);

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);

        $document = SourceDocument::first();
        $this->assertSame('failed', $document->status);
        $this->assertStringContainsString('Rate limited', $document->error);
        $this->assertSame(0, TemplateVersion::where('source_document_id', $document->id)->count());

        $this->get(route('imports.show', $document))->assertInertia(fn (Assert $page) => $page
            ->component('templates/import')
            ->where('document.status', 'failed'));

        $this->post(route('imports.reanalyze', $document))->assertRedirect();
        $this->assertSame('done', $document->fresh()->status);
        $this->assertSame(2, TemplateVersion::where('source_document_id', $document->id)->count());
    }

    public function test_large_forms_go_to_the_large_model_when_configured(): void
    {
        $client = app(OpenRouterClient::class);
        $this->assertSame('test/model', $client->modelFor(50_000), 'no routing unless configured');

        config(['services.openrouter.model_large' => 'test/large', 'services.openrouter.large_from_chars' => 2000]);
        $this->assertSame('test/model', $client->modelFor(1999));
        $this->assertSame('test/large', $client->modelFor(2000));

        $models = [];
        Http::fake(['openrouter.ai/*' => function ($request) use (&$models) {
            $models[] = $request['model'];

            return $this->llmAnswer($request);
        }]);
        config(['services.openrouter.large_from_chars' => 1]);
        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);

        $this->assertSame(['test/large', 'test/large'], $models);
        $this->assertSame('test/large', SourceDocument::first()->model);
    }

    public function test_an_invalid_answer_is_retried_once_on_the_fallback_model(): void
    {
        config(['services.openrouter.fallback' => 'test/fallback']);
        $models = [];
        Http::fake(['openrouter.ai/*' => function ($request) use (&$models) {
            $models[] = $request['model'];

            return $request['model'] === 'test/model'
                ? Http::response(['choices' => [['message' => ['content' => 'Sorry, I cannot do JSON.']]]])
                : $this->llmAnswer($request);
        }]);

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);

        $document = SourceDocument::first();
        $this->assertSame('done', $document->status);
        $this->assertSame(['test/model', 'test/fallback', 'test/model', 'test/fallback'], $models);
        $this->assertSame('test/fallback', $document->model);
        $this->assertSame(['test/fallback'], TemplateVersion::where('source_document_id', $document->id)->get()->pluck('analysis.model')->unique()->values()->all());
    }

    public function test_without_fallback_an_invalid_answer_fails_the_import(): void
    {
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => 'nope']]]])]);

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh1  Formulaire interne - demande de recrutement STELOGY.docx')]);

        $this->assertSame('failed', SourceDocument::first()->status);
        Http::assertSentCount(1);
    }

    public function test_missing_api_key_gives_a_readable_error(): void
    {
        config(['services.openrouter.key' => null]);
        Http::fake();

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);

        $this->assertSame('Clé OpenRouter manquante (OPENROUTER_API_KEY).', SourceDocument::first()->error);
        Http::assertNothingSent();
    }

    public function test_only_docx_files_are_accepted(): void
    {
        $this->actingAs($this->hr)
            ->post(route('templates.import'), ['document' => UploadedFile::fake()->create('form.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('document');
    }

    public function test_template_administration_is_reserved_to_hr_and_admins(): void
    {
        $employee = User::where('email', 'salarie2@hackrh.local')->first();
        $version = TemplateVersion::first();

        $this->actingAs($employee)->get(route('templates.index'))->assertForbidden();
        $this->actingAs($employee)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')])->assertForbidden();
        $this->actingAs($employee)->get(route('versions.edit', $version))->assertForbidden();
        $this->actingAs($employee)->post(route('versions.publish', $version))->assertForbidden();
    }

    public function test_review_then_publish_a_proposal(): void
    {
        $this->fakeLlm();
        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);
        $version = TemplateVersion::latest('id')->first(); // the evaluation form

        $this->post(route('versions.publish', $version))->assertSessionHasErrors('publish');
        $this->assertSame(TemplateVersionStatus::Draft, $version->fresh()->status);

        $schema = $version->schema;
        $schema['sections'][0]['fields'][0]['required'] = 'required';
        $workflow = ['steps' => [[
            'id' => 'salarie', 'kind' => 'signature', 'role_label' => 'Salarié', 'signer_source' => 'employee', 'signer' => null, 'confirmed' => true,
        ]]];

        $this->put(route('versions.update', $version), ['schema' => $schema, 'workflow' => $workflow, 'validator_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame([], $version->fresh()->publicationBlockers());

        // The other form of the same Word document is still a draft: publishing leads to it.
        $other = TemplateVersion::where('status', TemplateVersionStatus::Draft)->whereKeyNot($version->id)->first();
        $this->post(route('versions.publish', $version))->assertRedirect(route('versions.edit', $other));

        $version->refresh();
        $this->assertSame(TemplateVersionStatus::Published, $version->status);
        $this->assertSame($this->hr->id, $version->validator_id);

        $this->put(route('versions.update', $version), ['schema' => $schema, 'workflow' => $workflow])->assertSessionHasErrors('version');

        $this->post(route('versions.duplicate', $version))->assertRedirect();
        $this->assertSame(2, (int) FormTemplate::find($version->form_template_id)->versions()->max('number'));
    }

    private function runningImport(int $secondsSinceLastUpdate): SourceDocument
    {
        $document = SourceDocument::create([
            'original_name' => 'x.docx', 'disk' => 'local', 'path' => 'x.docx', 'mime_type' => 'application/zip',
            'size' => 1, 'sha256' => str_repeat('0', 64), 'uploaded_by' => $this->hr->id,
            'status' => 'analyzing', 'progress' => 49, 'started_at' => now()->subMinutes(10),
        ]);
        SourceDocument::whereKey($document->id)->update(['updated_at' => now()->subSeconds($secondsSinceLastUpdate)]);

        return $document;
    }

    public function test_an_analysis_that_stopped_reporting_is_shown_as_interrupted(): void
    {
        $stale = $this->runningImport(SourceDocument::STALE_AFTER_SECONDS + 30);
        $alive = $this->runningImport(5);

        $this->actingAs($this->hr)->get(route('imports.show', $stale))->assertInertia(fn (Assert $page) => $page
            ->where('document.status', 'failed')
            ->where('document.error', SourceDocument::INTERRUPTED));

        $this->assertSame('analyzing', $alive->fresh()->status);
    }

    public function test_a_crashed_job_marks_the_import_as_failed(): void
    {
        $document = $this->runningImport(5);

        (new AnalyzeSourceDocument($document->id))->failed(new \RuntimeException('killed'));

        $this->assertSame('failed', $document->fresh()->status);
        $this->assertSame(SourceDocument::INTERRUPTED, $document->fresh()->error);
    }

    public function test_the_dashboard_refreshes_itself_while_an_analysis_runs(): void
    {
        $document = $this->runningImport(5);

        $this->actingAs($this->hr)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('live', true)
            ->where('todo', fn ($todo) => collect($todo)->contains(fn ($item) => $item['kind'] === 'import' && $item['progress'] === 49)));

        $document->update(['status' => 'done']);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('live', false));
    }

    public function test_page_screenshots_are_sent_to_the_llm_and_shown_in_review(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $this->app->instance(DocumentRenderer::class, new class($png) extends DocumentRenderer
        {
            public function __construct(private string $png) {}

            public function render(string $docxPath, string $fileName = 'document.docx'): array
            {
                return [$this->png, $this->png];
            }
        });
        $this->fakeLlm();

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh1  Formulaire interne - demande de recrutement STELOGY.docx')]);

        $document = SourceDocument::first();
        $this->assertSame(2, $document->page_count);

        Http::assertSent(function ($request) {
            $content = $request['messages'][1]['content'];

            return is_array($content)
                && $content[0]['type'] === 'text'
                && count(array_filter($content, fn ($part) => $part['type'] === 'image_url' && str_starts_with($part['image_url']['url'], 'data:image/png;base64,'))) === 2;
        });

        $version = TemplateVersion::where('source_document_id', $document->id)->first();
        $this->get(route('versions.edit', $version))->assertInertia(fn (Assert $page) => $page->has('source.pages', 2));
        $this->get(route('versions.page', [$version, 1]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('versions.page', [$version, 3]))->assertNotFound();

        $this->actingAs(User::where('email', 'salarie2@hackrh.local')->first())->get(route('versions.page', [$version, 1]))->assertForbidden();
    }

    public function test_the_model_decides_required_fields_and_no_field_needs_review(): void
    {
        $result = (new ProposalNormalizer)->normalize([
            'title' => 'T',
            'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
                ['id' => 'a', 'label' => 'Nom :', 'type' => 'text', 'required' => true, 'options' => [], 'multiple' => false, 'columns' => [], 'rows' => [], 'visible_if' => null],
                ['id' => 'b', 'label' => 'Commentaires', 'type' => 'textarea', 'required' => false, 'options' => [], 'multiple' => false, 'columns' => [], 'rows' => [], 'visible_if' => null],
            ]]],
            'steps' => [['id' => 'drh', 'kind' => 'signature', 'role_label' => 'DRH', 'signer_source' => 'employee', 'signer_name' => null, 'signer_email' => null, 'certainty' => 'explicit', 'source' => '']],
            'notes' => [],
        ], 'Nom : | (vide)');

        $fields = $result['schema']['sections'][0]['fields'];
        $this->assertSame(['required', 'optional'], array_column($fields, 'required'));
        $this->assertSame(['CDD', 'Autre'], array_column((new ProposalNormalizer)->normalize(['title' => 'T', 'steps' => [], 'notes' => [], 'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
            ['id' => 'c', 'label' => 'Contrat', 'type' => 'choice', 'required' => true, 'multiple' => false, 'columns' => [], 'rows' => [], 'visible_if' => null,
                'options' => [['value' => 'cdd', 'label' => 'CDD – Durée :'], ['value' => 'autre', 'label' => 'Autre :']]],
        ]]]], '')['schema']['sections'][0]['fields'][0]['options'], 'label'));
        $this->assertSame('Nom', $fields[0]['label']);
        $this->assertArrayNotHasKey('certainty', $fields[0]);

        $result['workflow']['steps'][0]['confirmed'] = true;
        $this->assertSame([], FormSchema::publicationBlockers($result['schema'], $result['workflow']));
    }

    public function test_a_question_inside_a_signer_block_is_answered_by_that_signer(): void
    {
        $field = fn (array $f) => array_merge(['required' => true, 'options' => [], 'multiple' => false, 'columns' => [], 'rows' => [], 'visible_if' => null, 'filled_by' => null], $f);
        $step = fn (string $id, string $role) => ['id' => $id, 'kind' => 'signature', 'role_label' => $role, 'signer_source' => 'designate', 'signer_name' => null, 'signer_email' => null, 'certainty' => 'explicit', 'source' => ''];

        $result = (new ProposalNormalizer)->normalize([
            'title' => 'T',
            'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
                $field(['id' => 'job', 'label' => 'Poste', 'type' => 'text']),
                $field(['id' => 'budget', 'label' => 'Prévu au budget', 'type' => 'boolean', 'filled_by' => 'Validation DAF']),
                $field(['id' => 'ghost', 'label' => 'Avis', 'type' => 'boolean', 'filled_by' => 'nobody']),
            ]]],
            'steps' => [$step('Validation DAF', 'DAF')],
            'notes' => [],
        ], '');

        $fields = collect($result['schema']['sections'][0]['fields'])->keyBy('id');
        $this->assertSame('validation_daf', $fields['budget']['filled_by']);
        $this->assertSame('validation_daf', $result['workflow']['steps'][0]['id']);
        $this->assertArrayNotHasKey('filled_by', $fields['ghost']);
        $this->assertArrayNotHasKey('filled_by', $fields['job']);
        $this->assertStringContainsString('« Avis »', implode(' ', $result['notes']));
    }

    public function test_signer_fields_must_point_to_an_existing_step_and_cannot_drive_requester_fields(): void
    {
        $schema = ['version' => 1, 'title' => 'T', 'sections' => [['id' => 's', 'title' => 'S', 'fields' => [
            ['id' => 'budget', 'label' => 'Budget', 'type' => 'boolean', 'required' => 'required', 'filled_by' => 'removed_step'],
            ['id' => 'detail', 'label' => 'Détail', 'type' => 'text', 'required' => 'optional', 'visible_if' => ['field' => 'budget', 'op' => 'eq', 'value' => true]],
        ]]]];
        $workflow = ['steps' => [['id' => 'daf', 'kind' => 'signature', 'role_label' => 'DAF', 'signer_source' => 'designate', 'signer' => null, 'confirmed' => true]]];

        $text = implode(' ', FormSchema::publicationBlockers($schema, $workflow));
        $this->assertStringContainsString("« Budget » doit être rempli par une étape qui n'existe plus", $text);
        $this->assertStringContainsString('« Détail » dépend d\'une réponse donnée à la signature', $text);
    }

    public function test_steps_are_prefilled_from_the_role_directory(): void
    {
        $this->fakeLlm();

        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);

        $request = TemplateVersion::where('source_document_id', SourceDocument::first()->id)->get()
            ->firstWhere(fn ($v) => str_contains($v->schema['title'], 'Demande'));
        $steps = collect($request->workflow['steps'])->keyBy('role_label');

        // DRH from the directory; the manager ("Responsable hiérarchique") too, via the Manager synonym.
        $this->assertSame(['name' => 'Franck FANGUEIRO', 'email' => 'drh1@hackrh.local'], $steps['DRH']['signer']);
        $this->assertSame('preset', $steps['Responsable hiérarchique']['signer_source']);
        $this->assertSame('manager1@hackrh.local', $steps['Responsable hiérarchique']['signer']['email']);
        // Still to be confirmed by HR.
        $this->assertFalse($steps['DRH']['confirmed']);
    }

    public function test_several_word_files_are_queued_at_once(): void
    {
        $this->fakeLlm();

        $this->actingAs($this->hr)->post(route('templates.import'), ['documents' => [
            $this->upload('Rh1  Formulaire interne - demande de recrutement STELOGY.docx'),
            $this->upload('Rh8 - Formulaire Modification de situation.docx'),
        ]])->assertRedirect(route('templates.index'));

        $this->assertSame(2, SourceDocument::count());
        $this->assertSame(['done', 'done'], SourceDocument::pluck('status')->all());

        $this->post(route('templates.import'), ['documents' => [
            $this->upload('Rh8 - Formulaire Modification de situation.docx'),
            UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ]])->assertSessionHasErrors('documents.1');
        $this->assertSame(2, SourceDocument::count());
    }

    public function test_publishing_leads_to_the_next_draft_to_review(): void
    {
        $this->fakeLlm();
        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $this->upload('Rh10 - Demande de formation.docx')]);
        [$first, $second] = TemplateVersion::where('source_document_id', SourceDocument::first()->id)->orderBy('id')->get()->all();

        $schema = $first->schema;
        foreach ($schema['sections'] as &$section) {
            foreach ($section['fields'] as &$field) {
                $field['required'] = 'optional';
            }
        }
        unset($section, $field);
        $this->put(route('versions.update', $first), ['schema' => $schema, 'workflow' => ['steps' => [
            ['id' => 'employee', 'kind' => 'signature', 'role_label' => 'Salarié', 'signer_source' => 'employee', 'signer' => null, 'confirmed' => true],
        ]]])->assertSessionHasNoErrors();

        $this->post(route('versions.publish', $first))->assertRedirect(route('versions.edit', $second));
    }
}
