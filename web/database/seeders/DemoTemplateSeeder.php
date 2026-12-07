<?php

namespace Database\Seeders;

use App\Enums\TemplateVersionStatus;
use App\Models\Contact;
use App\Models\FormTemplate;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data: employees, signer directory and two published templates (RH1, RH9).
 * Names come from the Word files; emails are demo addresses (never inferred from the document).
 * Templates are published by HR, who therefore validates the forms built from them.
 */
class DemoTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Salarié 2', 'salarie2@hackrh.local'],
            ['Salarié 3', 'salarie3@hackrh.local'],
            ['Salarié 4', 'salarie4@hackrh.local'],
        ] as [$name, $email]) {
            User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => config('app.demo_password'), 'email_verified_at' => now()])
                ->syncRoles(['requester']);
        }

        foreach ([
            ['Franck FANGUEIRO', 'drh1@hackrh.local', 'DRH'],
            ['Christophe MAISONNEUVE', 'daf1@hackrh.local', 'DAF'],
            ['Rodolphe SCHOTT', 'daf2@hackrh.local', 'DAF'],
            ['Directeur 1', 'directeur1@hackrh.local', 'Directeur'],
            ['Manager 1', 'manager1@hackrh.local', 'Manager'],
        ] as [$name, $email, $title]) {
            Contact::updateOrCreate(['email' => $email], ['name' => $name, 'job_title' => $title]);
        }

        $hr = User::where('email', 'rh1@hackrh.local')->firstOrFail();

        $this->publish($hr, 'rh1-demande-recrutement', 'Rh1 - Demande de recrutement', 'rh1.json',
            'Demande interne de recrutement : poste, contrat, profil et rémunération.');
        $this->publish($hr, 'rh9-demande-formation', 'Rh9 - Demande de formation', 'rh9.json',
            'Demande de formation du salarié, avec avis du responsable hiérarchique.');
    }

    private function publish(User $hr, string $slug, string $name, string $file, string $description): void
    {
        $template = FormTemplate::firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'description' => $description, 'self_service' => true, 'created_by' => $hr->id],
        );

        if ($template->versions()->exists()) {
            return;
        }

        $definition = json_decode(file_get_contents(__DIR__.'/templates/'.$file), true, flags: JSON_THROW_ON_ERROR);

        TemplateVersion::create([
            'form_template_id' => $template->id,
            'number' => 1,
            'status' => TemplateVersionStatus::Draft,
            'schema' => $definition['schema'],
            'workflow' => $definition['workflow'],
            'created_by' => $hr->id,
        ])->publish($hr);
    }
}
