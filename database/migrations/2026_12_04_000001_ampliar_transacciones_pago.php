<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('transacciones', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('serie', 40)->nullable()->unique();
            $table->uuid('clave_operacion')->nullable();
            $table->string('pasarela', 40)->nullable();
            $table->string('moneda', 3)->default('MXN');
            $table->string('instrumento_prueba', 40)->nullable();
            $table->unique(['usuario_id', 'clave_operacion']);
        });
    }

    public function down(): void
    {
        Schema::table('transacciones', function (Blueprint $table) {
            $table->dropUnique(['usuario_id', 'clave_operacion']);
            $table->dropForeign(['usuario_id']);
            $table->dropColumn(['usuario_id', 'serie', 'clave_operacion', 'pasarela', 'moneda', 'instrumento_prueba']);
        });
    }
};
