<?php

namespace Database\Seeders;

use App\Enums\TemplateVersionStatus;
use App\Models\Contact;
use App\Models\FormTemplate;
use App\Models\TemplateVersion;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data: signer directory and a published RH1 template.
 * Names come from the Word files; emails are demo addresses (never inferred from the document).
 */
class DemoTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Franck FANGUEIRO', 'drh@hackrh.local', 'DRH'],
            ['Christophe MAISONNEUVE', 'daf@hackrh.local', 'DAF'],
            ['Rodolphe SCHOTT', 'daf2@hackrh.local', 'DAF'],
            ['Directeur (démo)', 'directeur@hackrh.local', 'Directeur'],
        ] as [$name, $email, $title]) {
            Contact::updateOrCreate(['email' => $email], ['name' => $name, 'job_title' => $title]);
        }

        $admin = User::where('email', 'admin@hackrh.local')->firstOrFail();
        $definition = json_decode(file_get_contents(__DIR__.'/templates/rh1.json'), true, flags: JSON_THROW_ON_ERROR);

        $template = FormTemplate::firstOrCreate(
            ['slug' => 'rh1-demande-recrutement'],
            ['name' => 'Rh1 - Demande de recrutement', 'created_by' => $admin->id],
        );

        if ($template->versions()->exists()) {
            return;
        }

        TemplateVersion::create([
            'form_template_id' => $template->id,
            'number' => 1,
            'status' => TemplateVersionStatus::Draft,
            'schema' => $definition['schema'],
            'workflow' => $definition['workflow'],
            'validator_id' => User::where('email', 'validator@hackrh.local')->value('id'),
            'created_by' => $admin->id,
        ])->publish($admin);
    }
}
