<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->uuid('uuid')->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 40);
            $table->text('notes')->nullable();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2);
            $table->decimal('total', 12, 2);
            // Parte que reduce el saldo de la venta y parte que se le devuelve al cliente.
            $table->decimal('applied_total', 12, 2)->default(0);
            $table->decimal('refunded_total', 12, 2)->default(0);
            $table->string('refund_form', 2)->nullable();
            $table->dateTime('issued_at');
            $table->timestamps();
            $table->index('issued_at');
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->decimal('tax_rate', 5, 4);
            $table->decimal('subtotal', 12, 2);
            $table->decimal('tax', 12, 2);
            // false = merma: el producto no regresa a la venta (dañado, garantía con el proveedor).
            $table->boolean('restock')->default(true);
            $table->timestamps();
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->integer('returned_quantity')->default(0)->after('quantity');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('credited_total', 12, 2)->default(0)->after('paid_total');
        });
    }

    public function down(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->dropColumn('credited_total'));
        Schema::table('sale_items', fn (Blueprint $table) => $table->dropColumn('returned_quantity'));
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
    }
};
