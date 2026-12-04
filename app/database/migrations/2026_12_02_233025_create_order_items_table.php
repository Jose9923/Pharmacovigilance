<?php

/**
 * Detalle de los medicamentos incluidos en cada pedido.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea una fila por línea de pedido con referencias al pedido y al medicamento.
     */
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->references('id')
                ->on('orders')
                ->onDelete('restrict');

            $table->foreignId('medication_id')
                ->references('id')
                ->on('medications')
                ->onDelete('restrict');

            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de líneas de pedido.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
