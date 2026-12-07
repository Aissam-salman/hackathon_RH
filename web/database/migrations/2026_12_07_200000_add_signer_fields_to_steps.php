<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('steps', function (Blueprint $table) {
            // Workflow step id in the template (fields with "filled_by" point to it).
            $table->string('template_step_id')->nullable()->after('position');
            // Answers given by the signer with their decision (e.g. DAF "Prévu au budget").
            $table->jsonb('decision_data')->nullable()->after('decision_comment');
        });
    }

    public function down(): void
    {
        Schema::table('steps', function (Blueprint $table) {
            $table->dropColumn(['template_step_id', 'decision_data']);
        });
    }
};
