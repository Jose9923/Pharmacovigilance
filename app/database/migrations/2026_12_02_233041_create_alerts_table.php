<?php

/**
 * Historial de envíos de alertas por canal, pedido y medicamento.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea el historial con el usuario responsable y una restricción que evita repetir la misma entrega.
     */
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('restrict');

            $table->foreignId('customer_id')
                ->references('id')
                ->on('customers')
                ->onDelete('restrict');

            $table->foreignId('order_id')
                ->references('id')
                ->on('orders')
                ->onDelete('restrict');

            $table->foreignId('medication_id')
                ->references('id')
                ->on('medications')
                ->onDelete('restrict');

            $table->enum('channel', ['email', 'sms'])->default('email');
            $table->timestamp('sent_at');
            $table->unique(['channel', 'order_id', 'medication_id'], 'alerts_channel_order_medication_unique');

            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla que guarda el historial de envíos.
     */
    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
