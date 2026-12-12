<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Costo al momento de vender: permite calcular el margen real por venta.
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 12, 2)->default(0)->after('unit_price');
        });

        // UUID simulado: ocupa el lugar del folio fiscal para relacionar el complemento de pago.
        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('folio');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
        });
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('unit_cost'));
    }
};
