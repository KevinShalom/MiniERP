<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Acceso con un clic a los usuarios demo. Solo existe cuando APP_DEMO=true,
 * pensado para que un reclutador pruebe cada rol sin escribir contraseñas.
 */
class DemoLoginController extends Controller
{
    public const USERS = [
        'admin' => ['email' => 'admin@minierp.test', 'label' => 'Administrador', 'description' => 'Acceso total: inventario, ventas, cobranza y usuarios', 'icon' => 'shield-check'],
        'vendedor' => ['email' => 'vendedor@minierp.test', 'label' => 'Vendedor', 'description' => 'Cotiza, vende, cobra y devuelve; no ve costos', 'icon' => 'shopping-cart'],
        'almacen' => ['email' => 'almacen@minierp.test', 'label' => 'Almacén', 'description' => 'Productos, almacenes, traspasos y compras', 'icon' => 'cube'],
        'cajero' => ['email' => 'cajero@minierp.test', 'label' => 'Cajero', 'description' => 'Solo punto de venta del mostrador y su corte de caja', 'icon' => 'calculator'],
        'finanzas' => ['email' => 'finanzas@minierp.test', 'label' => 'Finanzas', 'description' => 'Cobranza, cuentas por pagar y cortes; sin inventario', 'icon' => 'banknotes'],
    ];

    public function __invoke(Request $request, string $role): RedirectResponse
    {
        abort_unless(config('app.demo') && isset(self::USERS[$role]), 404);

        $user = User::where('email', self::USERS[$role]['email'])->first();

        if (! $user) {
            return redirect()->route('login')->with('status', 'No hay datos demo. Ejecuta: php artisan migrate --seed');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
