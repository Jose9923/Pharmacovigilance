<?php

/**
 * Catálogo al que apuntan los pedidos para indicar su estado de alerta.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea la tabla de estados con un nombre único por estado.
     */
    public function up(): void
    {
        Schema::create('alert_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });
    }

    /**
     * Elimina el catálogo de estados de alerta.
     */
    public function down(): void
    {
        Schema::dropIfExists('alert_statuses');
    }
};
