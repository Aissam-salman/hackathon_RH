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
            ['Paul Martin', 'paul.martin@hackrh.local'],
            ['Sophie Bernard', 'sophie.bernard@hackrh.local'],
            ['Karim Haddad', 'karim.haddad@hackrh.local'],
        ] as [$name, $email]) {
            User::firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password', 'email_verified_at' => now()])
                ->syncRoles(['requester']);
        }

        foreach ([
            ['Franck FANGUEIRO', 'drh@hackrh.local', 'DRH'],
            ['Christophe MAISONNEUVE', 'daf@hackrh.local', 'DAF'],
            ['Rodolphe SCHOTT', 'daf2@hackrh.local', 'DAF'],
            ['Directeur (démo)', 'directeur@hackrh.local', 'Directeur'],
            ['Manager (démo)', 'manager@hackrh.local', 'Responsable hiérarchique'],
        ] as [$name, $email, $title]) {
            Contact::updateOrCreate(['email' => $email], ['name' => $name, 'job_title' => $title]);
        }

        $hr = User::where('email', 'rh@hackrh.local')->firstOrFail();

        $this->publish($hr, 'rh1-demande-recrutement', 'Rh1 - Demande de recrutement', 'rh1.json',
            'Demande interne de recrutement : poste, contrat, profil et rémunération.');
        $this->publish($hr, 'rh9-demande-formation', 'Rh9 - Demande de formation', 'rh9.json',
            'Demande de formation du salarié, avec avis du responsable hiérarchique.');
    }

    private function publish(User $hr, string $slug, string $name, string $file, string $description): void
    {
        $template = FormTemplate::firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'description' => $description, 'created_by' => $hr->id],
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
