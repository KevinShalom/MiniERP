<?php

namespace App\Providers;

use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;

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

        // Las acciones de Livewire (peticiones a /livewire/update) vuelven a pasar por
        // los middlewares de permisos de la ruta original, no solo la carga inicial.
        Livewire::addPersistentMiddleware([PermissionMiddleware::class, EnsureEmailIsVerified::class]);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->mixedCase()->numbers()
            : Password::min(8));
    }
}
