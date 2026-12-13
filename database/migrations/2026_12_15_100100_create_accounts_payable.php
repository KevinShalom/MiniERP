<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            // Lo que se le debe al proveedor: valor (con IVA) de lo efectivamente recibido.
            $table->decimal('payable_total', 12, 2)->default(0)->after('total');
            $table->decimal('paid_total', 12, 2)->default(0)->after('payable_total');
            $table->date('due_date')->nullable()->after('expected_at');
            $table->string('supplier_invoice', 40)->nullable()->after('folio');
            $table->index('due_date');
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_form', 2);
            $table->date('paid_at');
            $table->string('reference', 100)->nullable();
            $table->timestamps();
            $table->index('paid_at');
        });

        // Órdenes que ya tenían mercancía recibida antes de esta versión.
        $rows = DB::table('purchase_order_items')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->where('purchase_order_items.received_quantity', '>', 0)
            ->groupBy('purchase_orders.id', 'purchase_orders.ordered_at', 'suppliers.payment_days')
            ->selectRaw('purchase_orders.id, purchase_orders.ordered_at, suppliers.payment_days, SUM(purchase_order_items.received_quantity * purchase_order_items.unit_cost * (1 + purchase_order_items.tax_rate)) as payable')
            ->get();

        foreach ($rows as $row) {
            DB::table('purchase_orders')->where('id', $row->id)->update([
                'payable_total' => round((float) $row->payable, 2),
                'due_date' => $row->ordered_at ? date('Y-m-d', strtotime($row->ordered_at.' +'.(int) $row->payment_days.' days')) : null,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropIndex(['due_date']);
            $table->dropColumn(['payable_total', 'paid_total', 'due_date', 'supplier_invoice']);
        });
    }
};
