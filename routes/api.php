<?php

use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use Illuminate\Support\Facades\Route;

// API REST protegida con tokens de Sanctum. Genera uno con: php artisan minierp:token correo@ejemplo.com
Route::middleware('auth:sanctum')->name('api.')->group(function () {
    Route::get('me', fn () => request()->user()->only('id', 'name', 'email'))->name('me');

    Route::apiResource('products', ProductController::class)->only(['index', 'show']);
    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::post('sales', [SaleController::class, 'store'])->name('sales.store');
    Route::post('sales/{sale}/confirm', [SaleController::class, 'confirm'])->name('sales.confirm');
});
