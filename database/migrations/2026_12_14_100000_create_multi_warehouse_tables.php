<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Existencias de cada producto en cada almacén. products.stock queda como el total.
        Schema::create('product_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->integer('stock')->default(0);
            $table->integer('min_stock')->nullable(); // null = usa el mínimo general del producto
            $table->string('location', 40)->nullable(); // pasillo / anaquel
            $table->timestamps();

            $table->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique()->nullable();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('borrador');
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->timestamps();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('transfer_id')->nullable()->after('purchase_order_id')->constrained()->nullOnDelete();
            $table->integer('total_after')->nullable()->after('stock_after');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('customer_id')->constrained()->restrictOnDelete();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('supplier_id')->constrained()->restrictOnDelete();
        });

        // Datos existentes: todo pasa a un almacén principal.
        if (DB::table('products')->exists()) {
            $now = now();
            $warehouseId = DB::table('warehouses')->insertGetId([
                'code' => 'PRI', 'name' => 'Almacén principal', 'is_default' => true, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);

            DB::table('products')->orderBy('id')->each(function ($product) use ($warehouseId, $now) {
                DB::table('product_stocks')->insert([
                    'product_id' => $product->id, 'warehouse_id' => $warehouseId, 'stock' => $product->stock,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            });

            DB::table('stock_movements')->update(['warehouse_id' => $warehouseId, 'total_after' => DB::raw('stock_after')]);
            DB::table('sales')->update(['warehouse_id' => $warehouseId]);
            DB::table('purchase_orders')->update(['warehouse_id' => $warehouseId]);
        }
    }

    public function down(): void
    {
        Schema::table('purchase_orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('warehouse_id'));
        Schema::table('sales', fn (Blueprint $table) => $table->dropConstrainedForeignId('warehouse_id'));
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('transfer_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropColumn('total_after');
        });
        Schema::dropIfExists('transfer_items');
        Schema::dropIfExists('transfers');
        Schema::dropIfExists('product_stocks');
        Schema::dropIfExists('warehouses');
    }
};
