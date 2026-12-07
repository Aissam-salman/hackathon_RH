<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            // Number of rendered page images stored next to the Word file (0 = no preview).
            $table->unsignedTinyInteger('page_count')->default(0)->after('extracted_html');
        });
    }

    public function down(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            $table->dropColumn('page_count');
        });
    }
};
