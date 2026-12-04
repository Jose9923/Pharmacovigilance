<?php

/**
 * Compras asociadas a un cliente y a un estado de alerta.
 */

use App\Models\AlertStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Crea los pedidos con fecha de compra y estado de alerta pendiente por defecto.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                ->references('id')
                ->on('customers')
                ->onDelete('restrict');

            $table->foreignId('alert_status_id')
                ->default(AlertStatus::PENDING)
                ->constrained('alert_statuses')
                ->restrictOnDelete();
            $table->dateTime('purchase_date')->index();

            $table->timestamps();
        });
    }

    /**
     * Elimina la tabla de pedidos.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
