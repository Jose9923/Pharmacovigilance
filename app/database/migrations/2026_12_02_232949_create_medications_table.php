<?php

/**
 * Catálogo de medicamentos que se pueden localizar por lote.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea la tabla de medicamentos con un índice en el número de lote.
     */
    public function up(): void
    {
        Schema::create('medications', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('lot_number')->index();
            $table->timestamps();
        });
    }

    /**
     * Elimina el catálogo de medicamentos.
     */
    public function down(): void
    {
        Schema::dropIfExists('medications');
    }
};
