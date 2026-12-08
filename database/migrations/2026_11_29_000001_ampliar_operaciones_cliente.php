<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->timestamp('fecha_limite')->nullable()->index();
            $table->uuid('clave_operacion')->nullable();
            $table->unique(['usuario_id', 'clave_operacion']);
        });
    }

    public function down(): void
    {
        Schema::table('ordenes', function (Blueprint $table) {
            $table->dropUnique(['usuario_id', 'clave_operacion']);
            $table->dropColumn(['fecha_limite', 'clave_operacion']);
        });
    }
};
