<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeSourceDocument;
use App\Models\Dossier;
use App\Models\FormTemplate;
use App\Models\SourceDocument;
use App\Models\User;
use App\Notifications\AnalysisFinished;
use App\Notifications\FormAwaitingValidation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationsTest extends TestCase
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

    private function notifyUser(User $user, array $data, bool $read = false): DatabaseNotification
    {
        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => AnalysisFinished::class,
            'data' => $data,
            'read_at' => $read ? now() : null,
        ]);
    }

    private function document(string $status = 'analyzing'): SourceDocument
    {
        return SourceDocument::create([
            'original_name' => 'x.docx', 'disk' => 'local', 'path' => 'x.docx', 'mime_type' => 'application/zip',
            'size' => 1, 'sha256' => str_repeat('0', 64), 'uploaded_by' => $this->hr->id,
            'status' => $status, 'progress' => 49, 'started_at' => now(),
        ]);
    }

    public function test_index_lists_the_notifications_with_the_unread_count(): void
    {
        $this->notifyUser($this->hr, ['title' => 'Old', 'body' => 'b', 'url' => url('/dossiers'), 'tone' => 'success'], read: true);
        $this->notifyUser($this->hr, ['title' => 'New', 'body' => 'b', 'url' => url('/dossiers'), 'tone' => 'action']);
        $this->notifyUser(User::where('email', 'salarie1@hackrh.local')->first(), ['title' => 'Not mine']);

        $this->actingAs($this->hr)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread', 1)
            ->assertJsonCount(2, 'items')
            ->assertJsonStructure(['unread', 'items' => [['id', 'title', 'body', 'tone', 'read', 'at']]])
            ->assertJsonMissing(['title' => 'Not mine']);
    }

    public function test_opening_a_notification_marks_it_read_and_follows_its_link(): void
    {
        $n = $this->notifyUser($this->hr, ['title' => 'T', 'url' => url('/dossiers')]);

        $this->actingAs($this->hr)->get(route('notifications.open', $n->id))->assertRedirect(url('/dossiers'));

        $this->assertNotNull($n->fresh()->read_at);
    }

    public function test_a_link_outside_the_application_is_not_followed(): void
    {
        foreach (['https://evil.example/phish', rtrim(url('/'), '/').'.evil.example/phish'] as $url) {
            $n = $this->notifyUser($this->hr, ['title' => 'T', 'url' => $url]);

            $this->actingAs($this->hr)->get(route('notifications.open', $n->id))->assertRedirect(route('dashboard'));
        }
    }

    public function test_someone_else_notification_cannot_be_opened(): void
    {
        $n = $this->notifyUser(User::where('email', 'salarie1@hackrh.local')->first(), ['title' => 'T', 'url' => url('/dossiers')]);

        $this->actingAs($this->hr)->get(route('notifications.open', $n->id))->assertNotFound();
        $this->assertNull($n->fresh()->read_at);
    }

    public function test_read_all_clears_the_unread_count(): void
    {
        $this->notifyUser($this->hr, ['title' => 'A']);
        $this->notifyUser($this->hr, ['title' => 'B']);

        $this->actingAs($this->hr)->postJson(route('notifications.read-all'))->assertOk()->assertJsonPath('unread', 0);

        $this->assertSame(0, $this->hr->unreadNotifications()->count());
    }

    public function test_guests_cannot_read_notifications(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    /** Regression: a failed form submission went "back" to the polled JSON and showed it raw. */
    public function test_polling_never_becomes_the_back_target_and_is_not_a_page(): void
    {
        $this->actingAs($this->hr)->get(route('dashboard'));
        $this->getJson(route('notifications.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame(route('dashboard'), session()->previousUrl());

        $this->get(route('notifications.index'))->assertRedirect(route('dashboard'));
    }

    public function test_the_uploader_is_notified_when_the_analysis_ends(): void
    {
        $field = ['id' => 'nom', 'label' => 'Nom', 'type' => 'text', 'help' => null, 'options' => [], 'multiple' => null, 'columns' => [], 'rows' => [],
            'visible_if' => null, 'certainty' => 'explicit', 'source' => 'Nom', 'required' => 'required'];
        $form = ['title' => 'Rh1 – Demande de recrutement', 'sections' => [['id' => 's', 'title' => 'S', 'fields' => [$field]]],
            'steps' => [['id' => 'salarie', 'kind' => 'signature', 'role_label' => 'Salarié', 'signer_source' => 'employee', 'signer_name' => null,
                'signer_email' => null, 'certainty' => 'explicit', 'source' => 'Signature']], 'notes' => []];
        Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['forms' => [$form]])]]]])]);

        $name = 'Rh1  Formulaire interne - demande de recrutement STELOGY.docx';
        $upload = new UploadedFile(base_path("tests/fixtures/docx/{$name}"), $name, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
        $this->actingAs($this->hr)->post(route('templates.import'), ['document' => $upload]);

        $document = SourceDocument::first();
        $this->assertSame('done', $document->status);
        $notification = $this->hr->notifications()->first();
        $this->assertSame(AnalysisFinished::class, $notification->type);
        $this->assertSame('Analyse terminée', $notification->data['title']);
        $this->assertSame(route('imports.show', $document->id), $notification->data['url']);
    }

    public function test_the_uploader_is_notified_when_the_analysis_crashes(): void
    {
        Notification::fake();
        $document = $this->document();

        (new AnalyzeSourceDocument($document->id))->failed(new \RuntimeException('killed'));

        Notification::assertSentTo($this->hr, AnalysisFinished::class, fn (AnalysisFinished $n) => $n->toArray($this->hr)['tone'] === 'error');
    }

    public function test_a_finished_analysis_is_not_announced_twice_by_a_late_failure(): void
    {
        Notification::fake();
        $document = $this->document('done');

        (new AnalyzeSourceDocument($document->id))->failed(new \RuntimeException('late'));

        Notification::assertNothingSent();
    }

    public function test_awaiting_validation_has_an_in_app_payload(): void
    {
        $requester = User::where('email', 'salarie1@hackrh.local')->first();
        $template = FormTemplate::where('slug', 'rh1-demande-recrutement')->first();
        $this->actingAs($requester)->post(route('dossiers.store', $template))->assertRedirect();
        $dossier = Dossier::latest('created_at')->first();

        $data = (new FormAwaitingValidation($dossier))->toArray($this->hr);

        $this->assertSame('Formulaire à valider', $data['title']);
        $this->assertStringContainsString($requester->name, $data['body']);
        $this->assertSame(route('dossiers.show', $dossier), $data['url']);
        $this->assertContains('database', (new FormAwaitingValidation($dossier))->via($this->hr));
    }
}
