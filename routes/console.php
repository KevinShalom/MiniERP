<?php

use App\Models\Sale;
use App\Models\User;
use App\Services\Cfdi\CfdiSealer;
use App\Services\Cfdi\CfdiValidator;
use App\Services\CfdiXmlBuilder;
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

Artisan::command('minierp:validar-cfdi {folio : Folio de la venta, por ejemplo V-000012}', function (string $folio) {
    $sale = Sale::where('folio', $folio)->first();

    if (! $sale) {
        $this->error("No existe la venta {$folio}.");

        return 1;
    }

    $xml = app(CfdiXmlBuilder::class)->build($sale);
    $errors = app(CfdiValidator::class)->validate($xml);
    $sealed = CfdiSealer::isAvailable() && app(CfdiSealer::class)->verify($xml);

    $this->line('Estructura (XSD oficial del SAT): '.($errors === [] ? '<info>válida</info>' : '<error>'.count($errors).' errores</error>'));
    foreach ($errors as $error) {
        $this->line('  - '.$error);
    }
    $this->line('Sello digital (CSD): '.($sealed ? '<info>correcto</info>' : '<comment>sin sello o no coincide</comment>'));
    $this->line('Timbre fiscal (PAC): <comment>no aplica, el sistema no está conectado a un PAC</comment>');

    return $errors === [] ? 0 : 1;
})->purpose('Valida el XML de una venta contra el XSD del SAT y verifica su sello');
