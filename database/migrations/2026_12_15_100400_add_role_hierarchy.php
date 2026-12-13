<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roles al estilo Discord: color para identificarlos y posición para la jerarquía
        // (nadie administra roles ni usuarios que estén a su nivel o arriba).
        Schema::table('roles', function (Blueprint $table) {
            $table->string('color', 20)->default('zinc')->after('description');
            $table->unsignedInteger('position')->default(1)->after('color');
        });

        if (DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['color', 'position']));
    }
};
