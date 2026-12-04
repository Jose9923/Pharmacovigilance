<?php

use App\Models\AlertStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('customer_id')
                ->references('id')
                ->on('customers')
                ->onDelete('restrict');

            $table->foreignId('alert_status_id')->default(AlertStatus::PENDING)->constrained('alert_statuses')->restrictOnDelete();
            $table->dateTime('purchase_date')->index();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
