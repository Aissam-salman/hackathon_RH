<?php

namespace App\Http\Controllers\Dossiers;

use App\Forms\FormSchema;
use App\Forms\RulesBuilder;
use App\Http\Controllers\Controller;
use App\Models\Dossier;
use App\Models\DossierAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Files attached to a dossier, stored on the private local disk. */
class AttachmentController extends Controller
{
    public function store(Request $request, Dossier $dossier): JsonResponse
    {
        Gate::authorize('update', $dossier);

        $field = collect(FormSchema::fields($dossier->templateVersion->schema))
            ->first(fn (array $f) => $f['id'] === $request->input('field_id') && $f['type'] === 'file');
        abort_unless($field, 422, 'Unknown file field.');

        $request->validate(['file' => ['required', ...RulesBuilder::uploadRules($field)]]);

        $file = $request->file('file');
        $attachment = $dossier->attachments()->create([
            'field_id' => $field['id'],
            'original_name' => $file->getClientOriginalName(),
            'disk' => 'local',
            'path' => $file->store("dossiers/{$dossier->id}", 'local'),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);

        return response()->json([
            'id' => $attachment->id,
            'field_id' => $attachment->field_id,
            'name' => $attachment->original_name,
            'size' => $attachment->size,
            'url' => route('attachments.show', $attachment),
        ], 201);
    }

    public function show(DossierAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment->dossier);

        return Storage::disk($attachment->disk)->download($attachment->path, $attachment->original_name);
    }
}
