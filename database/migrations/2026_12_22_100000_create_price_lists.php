<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lista de precios: un % general sobre el precio base y precios especiales por producto,
        // que pueden depender de la cantidad (mayoreo desde N piezas).
        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('description')->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity')->default(1);
            $table->decimal('price', 12, 2);
            $table->timestamps();
            $table->unique(['price_list_id', 'product_id', 'min_quantity']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('price_list_id')->nullable()->after('credit_days')->constrained()->nullOnDelete();
        });

        // Precio de lista del producto al momento de vender y descuento por partida.
        Schema::table('sale_items', function (Blueprint $table) {
            $table->decimal('list_price', 12, 2)->nullable()->after('unit_price');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('list_price');
            $table->decimal('discount', 12, 2)->default(0)->after('discount_percent');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0)->after('subtotal');
        });

        Schema::table('credit_note_items', function (Blueprint $table) {
            $table->decimal('discount', 12, 2)->default(0)->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('credit_note_items', fn (Blueprint $table) => $table->dropColumn('discount'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('discount'));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn(['list_price', 'discount_percent', 'discount']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropConstrainedForeignId('price_list_id'));
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
    }
};
