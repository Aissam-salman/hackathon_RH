<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress')->default(0)->after('status');
            $table->string('stage')->nullable()->after('progress');
            $table->unsignedInteger('fields_detected')->default(0)->after('stage');
            $table->unsignedInteger('estimated_seconds')->nullable()->after('fields_detected');
            $table->timestamp('started_at')->nullable()->after('estimated_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            $table->dropColumn(['progress', 'stage', 'fields_detected', 'estimated_seconds', 'started_at']);
        });
    }
};
