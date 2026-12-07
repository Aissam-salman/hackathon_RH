<?php

namespace App\Models;

use App\Enums\TemplateVersionStatus;
use App\Forms\FormSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use LogicException;

class TemplateVersion extends Model
{
    protected $fillable = [
        'form_template_id', 'number', 'status', 'schema', 'workflow', 'analysis',
        'source_document_id', 'validator_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => TemplateVersionStatus::class,
            'schema' => 'array',
            'workflow' => 'array',
            'analysis' => 'array',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A published version is frozen: dossiers created from it must never change (CDC 4.3).
        static::updating(function (self $version) {
            if ($version->getOriginal('status') !== TemplateVersionStatus::Draft
                && $version->isDirty(['schema', 'workflow', 'validator_id', 'number', 'form_template_id'])) {
                throw new LogicException('A published template version cannot be modified; create a new version.');
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FormTemplate::class, 'form_template_id');
    }

    public function dossiers(): HasMany
    {
        return $this->hasMany(Dossier::class);
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(SourceDocument::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validator_id');
    }

    /** @return list<string> */
    public function publicationBlockers(): array
    {
        return FormSchema::publicationBlockers($this->schema ?? [], $this->workflow ?? []);
    }

    /** New draft copied from this version, for editing (CDC 4.4). */
    public function duplicateAsDraft(User $author): self
    {
        return self::create([
            'form_template_id' => $this->form_template_id,
            'number' => $this->template->nextVersionNumber(),
            'status' => TemplateVersionStatus::Draft,
            'schema' => $this->schema,
            'workflow' => $this->workflow,
            'source_document_id' => $this->source_document_id,
            'validator_id' => $this->validator_id,
            'created_by' => $author->id,
        ]);
    }

    /** Publishes this draft and archives the previously published version. */
    public function publish(User $publisher): void
    {
        if ($this->status !== TemplateVersionStatus::Draft) {
            throw new LogicException('Only a draft can be published.');
        }

        if ($blockers = $this->publicationBlockers()) {
            throw new LogicException('Publication blocked: '.implode(' ', $blockers));
        }

        DB::transaction(function () use ($publisher) {
            self::where('form_template_id', $this->form_template_id)
                ->where('status', TemplateVersionStatus::Published)
                ->update(['status' => TemplateVersionStatus::Archived]);

            $this->forceFill([
                // HR usually validates the forms built from the templates they publish.
                'validator_id' => $this->validator_id ?? $publisher->id,
                'status' => TemplateVersionStatus::Published,
                'published_by' => $publisher->id,
                'published_at' => now(),
            ])->save();
        });
    }
}
