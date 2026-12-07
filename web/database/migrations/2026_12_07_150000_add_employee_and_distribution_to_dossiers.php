<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            // Employee the dossier is about; may differ from the requester when HR fills it on their behalf.
            $table->foreignId('employee_id')->nullable()->after('requester_id')->constrained('users')->nullOnDelete();
            // HR user who sent this form to the requester to fill in.
            $table->foreignId('distributed_by')->nullable()->after('employee_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dossiers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('distributed_by');
            $table->dropConstrainedForeignId('employee_id');
        });
    }
};
