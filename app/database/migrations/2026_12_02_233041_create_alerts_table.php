<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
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

            $table->timestamp('sent_at');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};