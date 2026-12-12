<?php

namespace App\Providers;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale('es');

        // El rol admin tiene todos los permisos sin tener que asignarlos uno por uno.
        Gate::before(fn ($user) => $user->hasRole('admin') ? true : null);
    }
}
