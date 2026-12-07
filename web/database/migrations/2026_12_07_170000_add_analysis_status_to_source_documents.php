<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            $table->string('status')->default('pending')->after('sha256'); // pending | analyzing | done | failed
            $table->text('error')->nullable()->after('status');
            $table->string('model')->nullable()->after('error');
            $table->timestamp('analyzed_at')->nullable()->after('model');
        });
    }

    public function down(): void
    {
        Schema::table('source_documents', function (Blueprint $table) {
            $table->dropColumn(['status', 'error', 'model', 'analyzed_at']);
        });
    }
};
