<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('rfc', 13);
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('tax_regime', 3)->default('616');
            $table->string('zip_code', 5);
            $table->string('cfdi_use', 4)->default('G03');
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index('rfc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
