<?php

use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\PurchaseDocumentController;
use App\Http\Controllers\ReportExportController;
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
    Route::middleware('permission:inventario.gestionar')->group(function () {
        Route::get('movimientos', Livewire\Inventory\Movements::class)->name('movements.index');
        Route::get('almacenes', Livewire\Warehouses\Index::class)->name('warehouses.index');
        Route::get('traspasos', Livewire\Transfers\Index::class)->name('transfers.index');
        Route::get('traspasos/nuevo', Livewire\Transfers\Form::class)->name('transfers.create');
        Route::get('traspasos/{transfer}/editar', Livewire\Transfers\Form::class)->name('transfers.edit');
        Route::get('traspasos/{transfer}', Livewire\Transfers\Show::class)->name('transfers.show');
    });

    // Ventas
    Route::middleware('permission:ventas.gestionar')->group(function () {
        Route::get('clientes', Livewire\Customers\Index::class)->name('customers.index');
        Route::get('ventas', Livewire\Sales\Index::class)->name('sales.index');
        Route::get('ventas/nueva', Livewire\Sales\Form::class)->name('sales.create');
        Route::get('ventas/{sale}/editar', Livewire\Sales\Form::class)->name('sales.edit');
        Route::get('ventas/{sale}', Livewire\Sales\Show::class)->name('sales.show');
        Route::get('ventas/{sale}/pdf', [SaleDocumentController::class, 'pdf'])->name('sales.pdf');
        Route::get('ventas/{sale}/xml', [SaleDocumentController::class, 'xml'])->name('sales.xml');
        Route::get('ventas/{sale}/pagos/{payment}/rep', [SaleDocumentController::class, 'paymentComplement'])->name('sales.rep');
        Route::get('cuentas-por-cobrar', Livewire\Receivables\Index::class)->name('receivables.index');
    });

    // Compras
    Route::middleware('permission:compras.gestionar')->group(function () {
        Route::get('proveedores', Livewire\Suppliers\Index::class)->name('suppliers.index');
        Route::get('compras', Livewire\Purchases\Index::class)->name('purchases.index');
        Route::get('compras/nueva', Livewire\Purchases\Form::class)->name('purchases.create');
        Route::get('compras/{order}/editar', Livewire\Purchases\Form::class)->name('purchases.edit');
        Route::get('compras/{order}', Livewire\Purchases\Show::class)->name('purchases.show');
        Route::get('compras/{order}/pdf', [PurchaseDocumentController::class, 'pdf'])->name('purchases.pdf');
    });

    // Reportes
    Route::middleware('permission:reportes.ver')->group(function () {
        Route::get('reportes', Livewire\Reports\Index::class)->name('reports.index');
        Route::get('reportes/exportar/{report}', ReportExportController::class)->name('reports.export');
    });

    // Administración
    Route::get('bitacora', Livewire\Audit\Index::class)
        ->middleware('permission:usuarios.gestionar')->name('audit.index');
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
