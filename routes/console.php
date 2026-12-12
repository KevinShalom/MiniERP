<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('minierp:token {email} {--name=api}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("No existe un usuario con el correo {$email}.");

        return 1;
    }

    $token = $user->createToken($this->option('name'))->plainTextToken;
    $this->info('Token generado. Úsalo en el header: Authorization: Bearer <token>');
    $this->line($token);
})->purpose('Genera un token de API (Sanctum) para un usuario');

Artisan::command('minierp:reset-demo', function () {
    if (! config('app.demo')) {
        $this->error('Solo disponible con APP_DEMO=true.');

        return 1;
    }

    $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);
    $this->info('Datos demo restaurados.');
})->purpose('Borra la base y vuelve a cargar los datos demo');

// En la demo pública, los datos se restauran cada noche.
Schedule::command('minierp:reset-demo')->dailyAt('03:00')->when(fn () => config('app.demo'));
