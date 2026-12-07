<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Authorized directory of people who can be designated as signers (CDC 4.2: emails never come from the LLM).
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('job_title')->nullable();
            $table->timestamps();
        });

        // Uploaded Word files, kept on a private disk.
        Schema::create('source_documents', function (Blueprint $table) {
            $table->id();
            $table->string('original_name');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->longText('extracted_html')->nullable();
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        // Immutable once published: existing dossiers stay bound to their version (CDC 4.3, 4.4).
        Schema::create('template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status')->default('draft'); // draft | published | archived
            $table->jsonb('schema');   // form DSL, see docs/form-dsl.md
            $table->jsonb('workflow'); // signature circuit
            $table->jsonb('analysis')->nullable(); // raw LLM proposal, for provenance
            $table->foreignId('source_document_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('validator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('published_by')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['form_template_id', 'number']);
            $table->index(['form_template_id', 'status']);
        });

        Schema::create('dossiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference')->unique();
            $table->foreignId('template_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('validator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('state');
            $table->jsonb('data')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('state');
        });

        Schema::create('dossier_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('dossier_id')->constrained()->cascadeOnDelete();
            $table->string('field_id');
            $table->string('original_name');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->timestamps();
        });

        // Pre-signature validation decision by the form validator (CDC 5.2).
        Schema::create('form_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('dossier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users');
            $table->string('decision'); // approved | rejected
            $table->text('comment')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();
        });

        // Frozen, readable copy of the validated content; signatures apply to this exact version (CDC 5.2).
        Schema::create('snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('dossier_id')->constrained()->cascadeOnDelete();
            $table->jsonb('content');
            $table->char('sha256', 64);
            $table->timestamp('created_at');
        });

        Schema::create('steps', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('dossier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('snapshot_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position');
            $table->string('kind'); // signature | approval
            $table->string('role_label');
            $table->string('signer_name')->nullable();
            $table->string('signer_email')->nullable();
            $table->string('status')->default('waiting'); // waiting | invited | signed | refused | cancelled
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->text('last_send_error')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_comment')->nullable();
            $table->timestamps();

            $table->unique(['dossier_id', 'position']);
        });

        // Only the SHA-256 of the token is stored; the plaintext exists only in the email.
        Schema::create('sign_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('step_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('created_at');
        });

        // Append-only, hash-chained log. unique(prev_hash) forbids forks in the chain.
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('dossier_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event');
            $table->string('actor_type'); // user | signer | system
            $table->string('actor_id')->nullable();
            $table->string('actor_label')->nullable();
            $table->jsonb('payload')->nullable();
            $table->char('prev_hash', 64)->unique();
            $table->char('hash', 64)->unique();
            $table->string('occurred_at', 32); // stored as string so the hashed value round-trips exactly

            $table->index(['dossier_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'audit_events', 'sign_tokens', 'steps', 'snapshots', 'form_reviews',
            'dossier_attachments', 'dossiers', 'template_versions', 'form_templates',
            'source_documents', 'contacts',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
