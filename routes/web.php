<?php

use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\SaleDocumentController;
use App\Livewire;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : view('welcome');
})->name('home');

Route::post('demo/{role}', DemoLoginController::class)
    ->middleware('throttle:20,1')
    ->name('demo.login');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', Livewire\Dashboard::class)->name('dashboard');

    // Inventario
    Route::get('productos', Livewire\Products\Index::class)->name('products.index');
    Route::get('productos/{product}/kardex', Livewire\Products\Kardex::class)->name('products.kardex');
    Route::get('categorias', Livewire\Categories\Index::class)
        ->middleware('permission:productos.gestionar')->name('categories.index');
    Route::get('movimientos', Livewire\Inventory\Movements::class)
        ->middleware('permission:inventario.gestionar')->name('movements.index');

    // Ventas
    Route::middleware('permission:ventas.gestionar')->group(function () {
        Route::get('clientes', Livewire\Customers\Index::class)->name('customers.index');
        Route::get('ventas', Livewire\Sales\Index::class)->name('sales.index');
        Route::get('ventas/nueva', Livewire\Sales\Form::class)->name('sales.create');
        Route::get('ventas/{sale}/editar', Livewire\Sales\Form::class)->name('sales.edit');
        Route::get('ventas/{sale}', Livewire\Sales\Show::class)->name('sales.show');
        Route::get('ventas/{sale}/pdf', [SaleDocumentController::class, 'pdf'])->name('sales.pdf');
        Route::get('ventas/{sale}/xml', [SaleDocumentController::class, 'xml'])->name('sales.xml');
        Route::get('cuentas-por-cobrar', Livewire\Receivables\Index::class)->name('receivables.index');
    });

    // Administración
    Route::get('usuarios', Livewire\Users\Index::class)
        ->middleware('permission:usuarios.gestionar')->name('users.index');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
