<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('establecimiento_insumo_actividad_calificaciones', function (Blueprint $table) {
            $table->string('observacion', 500)->nullable()->after('nota');
        });

        Schema::table('establecimiento_cierre_actividad_calificaciones', function (Blueprint $table) {
            $table->string('observacion', 500)->nullable()->after('nota');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('establecimiento_insumo_actividad_calificaciones', function (Blueprint $table) {
            $table->dropColumn('observacion');
        });

        Schema::table('establecimiento_cierre_actividad_calificaciones', function (Blueprint $table) {
            $table->dropColumn('observacion');
        });
    }
};
