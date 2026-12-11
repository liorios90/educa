<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('informe_disenos', function (Blueprint $table) {
            $table->boolean('activo')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('informe_disenos', function (Blueprint $table) {
            $table->dropColumn('activo');
        });
    }
};
