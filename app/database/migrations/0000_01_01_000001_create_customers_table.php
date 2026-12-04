<?php

/**
 * Datos de contacto de los compradores que pueden recibir alertas.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea la tabla de clientes con correo y teléfono opcional.
     */
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de clientes.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
