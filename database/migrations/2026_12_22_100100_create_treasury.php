<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cuentas donde vive el dinero: bancos y la caja general (caja fuerte de la tienda).
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('type', 10); // banco | caja
            $table->string('bank', 40)->nullable();
            $table->string('last4', 4)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_account_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // ingreso | egreso
            $table->decimal('amount', 14, 2);
            $table->date('date');
            $table->string('category', 30);
            $table->string('concept', 160);
            $table->string('reference', 100)->nullable();
            $table->nullableMorphs('source');
            $table->uuid('transfer_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->timestamps();
            $table->index(['bank_account_id', 'date']);
            $table->index('category');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('bank_account_id')->nullable()->after('sale_id')->constrained()->nullOnDelete();
        });

        Schema::table('supplier_payments', function (Blueprint $table) {
            $table->foreignId('bank_account_id')->nullable()->after('supplier_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_account_id'));
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('bank_account_id'));
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_accounts');
    }
};
