<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_templates', function (Blueprint $table) {
            // Access setting (not form content): employees may fill this template in on their own.
            $table->boolean('self_service')->default(false)->after('description');
        });

        // Carry over the flag previously stored in the published workflow.
        foreach (DB::table('template_versions')->where('status', 'published')->get(['form_template_id', 'workflow']) as $version) {
            if ((json_decode($version->workflow, true)['self_service'] ?? false) === true) {
                DB::table('form_templates')->where('id', $version->form_template_id)->update(['self_service' => true]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('form_templates', function (Blueprint $table) {
            $table->dropColumn('self_service');
        });
    }
};
