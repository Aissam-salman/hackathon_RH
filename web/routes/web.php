<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dossiers\AttachmentController;
use App\Http\Controllers\Dossiers\DistributionController;
use App\Http\Controllers\Dossiers\DossierActionController;
use App\Http\Controllers\Dossiers\DossierController;
use App\Http\Controllers\Dossiers\FormCatalogController;
use App\Http\Controllers\Dossiers\ReviewController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Signing\SignController;
use App\Http\Controllers\Templates\ContactController;
use App\Http\Controllers\Templates\TemplateController;
use App\Http\Controllers\Templates\TemplateVersionController;
use App\Http\Middleware\SigningHeaders;
use Illuminate\Support\Facades\Route;

// No marketing page: the app opens on the dashboard (guests are sent to the login page).
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('onboarding/complete', [OnboardingController::class, 'complete'])->name('onboarding.complete');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('notifications.open');

    // HR launches processes from the template list; employees fill in self-service forms from this catalog.
    Route::get('formulaires', FormCatalogController::class)->name('forms.catalog');
    Route::redirect('forms', '/templates')->name('forms.index');
    Route::post('forms/{template}/dossiers', [DossierController::class, 'store'])->name('dossiers.store');
    Route::post('forms/{template}/distribute', [DistributionController::class, 'store'])->name('forms.distribute');

    Route::get('dossiers', [DossierController::class, 'index'])->name('dossiers.index');
    Route::get('historique', [DossierController::class, 'history'])->name('dossiers.history');
    Route::get('dossiers/{dossier}', [DossierController::class, 'show'])->name('dossiers.show');
    Route::get('dossiers/{dossier}/edit', [DossierController::class, 'edit'])->name('dossiers.edit');
    Route::get('dossiers/{dossier}/pdf', [DossierController::class, 'pdf'])->name('dossiers.pdf');
    Route::put('dossiers/{dossier}', [DossierController::class, 'update'])->name('dossiers.update');
    Route::post('dossiers/{dossier}/submit', [DossierController::class, 'submit'])->name('dossiers.submit');
    Route::post('dossiers/{dossier}/reopen', [DossierActionController::class, 'reopen'])->name('dossiers.reopen');
    Route::post('dossiers/{dossier}/cancel', [DossierActionController::class, 'cancel'])->name('dossiers.cancel');
    Route::post('steps/{step}/resend', [DossierActionController::class, 'resend'])->name('steps.resend');

    // Validation now lives in the process list ("À valider" filter).
    Route::redirect('reviews', '/dossiers?filtre=a-valider')->name('reviews.index');
    Route::post('dossiers/{dossier}/review', [ReviewController::class, 'store'])->name('reviews.store');

    Route::get('templates', [TemplateController::class, 'index'])->name('templates.index');
    Route::get('annuaire', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('annuaire', [ContactController::class, 'store'])->name('contacts.store');
    Route::put('annuaire/{contact}', [ContactController::class, 'update'])->name('contacts.update');
    Route::delete('annuaire/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
    Route::post('templates/import', [TemplateController::class, 'import'])->middleware('throttle:llm')->name('templates.import');
    Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    Route::post('templates/{template}/self-service', [TemplateController::class, 'selfService'])->name('templates.self-service');
    Route::post('templates/{template}/archive', [TemplateController::class, 'archive'])->name('templates.archive');
    Route::post('templates/{template}/restore', [TemplateController::class, 'restore'])->name('templates.restore');
    Route::post('templates/{template}/shelve', [TemplateController::class, 'shelve'])->name('templates.shelve');
    Route::get('imports/{document}', [TemplateController::class, 'showImport'])->name('imports.show');
    Route::post('imports/{document}/reanalyze', [TemplateController::class, 'reanalyze'])->middleware('throttle:llm')->name('imports.reanalyze');
    Route::delete('imports/{document}', [TemplateController::class, 'cancelImport'])->name('imports.cancel');
    Route::get('versions/{version}/edit', [TemplateVersionController::class, 'edit'])->name('versions.edit');
    Route::get('versions/{version}/pages/{page}', [TemplateVersionController::class, 'page'])->whereNumber('page')->name('versions.page');
    Route::put('versions/{version}', [TemplateVersionController::class, 'update'])->name('versions.update');
    Route::post('versions/{version}/publish', [TemplateVersionController::class, 'publish'])->name('versions.publish');
    Route::post('versions/{version}/duplicate', [TemplateVersionController::class, 'duplicate'])->name('versions.duplicate');

    Route::post('dossiers/{dossier}/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
});

// Public signing links: no account, explicit POST to decide, throttled, never cached (CDC 6.2, 6.3).
Route::middleware([SigningHeaders::class, 'throttle:30,1'])->prefix('sign')->name('sign.')->group(function () {
    Route::get('done', [SignController::class, 'done'])->name('done');
    Route::get('{token}', [SignController::class, 'show'])->name('show');
    Route::post('{token}', [SignController::class, 'decide'])->name('decide');
    Route::get('{token}/attachments/{attachment}', [SignController::class, 'attachment'])->whereNumber('attachment')->name('attachment');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Unknown URLs go through the web middleware (session, auth) so the 404 page knows who is signed in.
Route::fallback(fn () => abort(404));
