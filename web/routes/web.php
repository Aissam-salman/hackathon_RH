<?php

use App\Http\Controllers\Dossiers\AttachmentController;
use App\Http\Controllers\Dossiers\DossierController;
use App\Http\Controllers\Dossiers\FormCatalogController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

    Route::get('forms', FormCatalogController::class)->name('forms.index');
    Route::post('forms/{template}/dossiers', [DossierController::class, 'store'])->name('dossiers.store');

    Route::get('dossiers', [DossierController::class, 'index'])->name('dossiers.index');
    Route::get('dossiers/{dossier}', [DossierController::class, 'show'])->name('dossiers.show');
    Route::get('dossiers/{dossier}/edit', [DossierController::class, 'edit'])->name('dossiers.edit');
    Route::put('dossiers/{dossier}', [DossierController::class, 'update'])->name('dossiers.update');
    Route::post('dossiers/{dossier}/submit', [DossierController::class, 'submit'])->name('dossiers.submit');

    Route::post('dossiers/{dossier}/attachments', [AttachmentController::class, 'store'])->name('attachments.store');
    Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
