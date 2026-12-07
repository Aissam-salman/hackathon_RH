<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// First deployment: demo accounts, directory and templates, only on an empty database
// (so templates HR deleted are not brought back on every deploy).
Artisan::command('demo:seed-if-empty', function () {
    if (User::query()->exists()) {
        $this->info('Database already has users: demo data not seeded.');

        return;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Seed demo data on an empty database');
