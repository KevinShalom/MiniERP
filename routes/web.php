<?php

use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\PosPrintController;
use App\Http\Controllers\PurchaseDocumentController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SaleDocumentController;
use App\Livewire;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('dashboard') : view('welcome');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', Livewire\Dashboard::class)->name('dashboard');

    // Inventario
    Route::middleware('permission:productos.ver')->group(function () {
        Route::get('productos', Livewire\Products\Index::class)->name('products.index');
        Route::get('productos/{product}/kardex', Livewire\Products\Kardex::class)->name('products.kardex');
    });
    Route::get('categorias', Livewire\Categories\Index::class)
        ->middleware('permission:productos.gestionar')->name('categories.index');
    Route::middleware('permission:inventario.ver')->group(function () {
        Route::get('movimientos', Livewire\Inventory\Movements::class)->name('movements.index');
        Route::get('almacenes', Livewire\Warehouses\Index::class)->name('warehouses.index');
        Route::get('traspasos', Livewire\Transfers\Index::class)->name('transfers.index');
        Route::get('traspasos/nuevo', Livewire\Transfers\Form::class)->middleware('permission:inventario.gestionar')->name('transfers.create');
        Route::get('traspasos/{transfer}/editar', Livewire\Transfers\Form::class)->middleware('permission:inventario.gestionar')->name('transfers.edit');
        Route::get('traspasos/{transfer}', Livewire\Transfers\Show::class)->name('transfers.show');
    });

    // Ventas
    Route::middleware('permission:ventas.ver')->group(function () {
        Route::get('clientes', Livewire\Customers\Index::class)->name('customers.index');
        Route::get('ventas', Livewire\Sales\Index::class)->name('sales.index');
        Route::get('ventas/nueva', Livewire\Sales\Form::class)->middleware('permission:ventas.gestionar')->name('sales.create');
        Route::get('ventas/{sale}/editar', Livewire\Sales\Form::class)->middleware('permission:ventas.gestionar')->name('sales.edit');
        Route::get('ventas/{sale}', Livewire\Sales\Show::class)->name('sales.show');
        Route::get('ventas/{sale}/pdf', [SaleDocumentController::class, 'pdf'])->name('sales.pdf');
        Route::get('ventas/{sale}/xml', [SaleDocumentController::class, 'xml'])->name('sales.xml');
        Route::get('ventas/{sale}/pagos/{payment}/rep', [SaleDocumentController::class, 'paymentComplement'])->name('sales.rep');
        Route::get('cuentas-por-cobrar', Livewire\Receivables\Index::class)->name('receivables.index');
        Route::get('ventas/{sale}/devolucion', Livewire\Returns\Form::class)->middleware('permission:devoluciones.gestionar')->name('returns.create');
        Route::get('devoluciones', Livewire\Returns\Index::class)->name('returns.index');
        Route::get('listas-de-precios', Livewire\PriceLists\Index::class)->middleware('permission:precios.gestionar')->name('price-lists.index');
        Route::get('devoluciones/{note}/pdf', [SaleDocumentController::class, 'creditNotePdf'])->name('returns.pdf');
        Route::get('devoluciones/{note}/xml', [SaleDocumentController::class, 'creditNoteXml'])->name('returns.xml');
    });

    // Compras
    Route::middleware('permission:compras.ver')->group(function () {
        Route::get('proveedores', Livewire\Suppliers\Index::class)->name('suppliers.index');
        Route::get('compras', Livewire\Purchases\Index::class)->name('purchases.index');
        Route::get('compras/nueva', Livewire\Purchases\Form::class)->middleware('permission:compras.gestionar')->name('purchases.create');
        Route::get('compras/{order}/editar', Livewire\Purchases\Form::class)->middleware('permission:compras.gestionar')->name('purchases.edit');
        Route::get('compras/{order}', Livewire\Purchases\Show::class)->name('purchases.show');
        Route::get('compras/{order}/pdf', [PurchaseDocumentController::class, 'pdf'])->name('purchases.pdf');
        Route::get('cuentas-por-pagar', Livewire\Payables\Index::class)->name('payables.index');
    });

    // Punto de venta
    Route::middleware('permission:pos.usar')->group(function () {
        Route::get('punto-de-venta', Livewire\Pos\Terminal::class)->name('pos.index');
        Route::get('punto-de-venta/corte', Livewire\Pos\Close::class)->name('pos.close');
    });
    Route::get('punto-de-venta/ticket/{sale}', [PosPrintController::class, 'ticket'])->name('pos.ticket');
    Route::middleware('permission:pos.usar|caja.supervisar')->group(function () {
        Route::get('cortes', Livewire\Pos\Sessions::class)->name('cash.index');
        Route::get('cortes/{session}', Livewire\Pos\SessionShow::class)->name('cash.show');
        Route::get('cortes/{session}/imprimir', [PosPrintController::class, 'close'])->name('cash.print');
    });

    // Caja y bancos
    Route::get('bancos', Livewire\Banks\Index::class)->middleware('permission:bancos.ver')->name('banks.index');

    // Reportes
    Route::middleware('permission:reportes.ver')->group(function () {
        Route::get('reportes', Livewire\Reports\Index::class)->name('reports.index');
        Route::get('reportes/exportar/{report}', ReportExportController::class)->name('reports.export');
    });

    // Importar desde Excel
    Route::middleware('permission:productos.gestionar|ventas.gestionar|inventario.gestionar')->group(function () {
        Route::get('importar', Livewire\Imports\Index::class)->name('imports.index');
        Route::get('importar/plantilla/{type}', ImportTemplateController::class)->name('imports.template');
    });

    // Administración
    Route::get('bitacora', Livewire\Audit\Index::class)
        ->middleware('permission:bitacora.ver')->name('audit.index');
    Route::middleware('permission:usuarios.gestionar')->group(function () {
        Route::get('usuarios', Livewire\Users\Index::class)->name('users.index');
        Route::get('roles', Livewire\Roles\Index::class)->name('roles.index');
    });
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
