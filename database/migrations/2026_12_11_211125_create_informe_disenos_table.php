<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('informe_disenos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establecimiento_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('nombre');
            $table->string('base');
            $table->json('bloques');
            $table->timestamps();

            $table->unique(['establecimiento_id', 'nombre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('informe_disenos');
    }
};
