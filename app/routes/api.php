<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\MedicationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('login', [UserController::class, 'login'])->name('login');
Route::post('refresh', [UserController::class, 'refresh'])->name('refresh');

Route::middleware('auth:api')->group(function () {
    Route::get('medications/search', [MedicationController::class, 'search']);
    Route::post('alerts/send', [AlertController::class, 'send']);

    Route::apiResource('users', UserController::class)->parameters(['users' => 'id'])->except('update');
    Route::put('users/{id}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{id}', [UserController::class, 'patch'])->name('users.patch');

    Route::apiResource('customers', CustomerController::class)->parameters(['customers' => 'id'])->except('update');
    Route::put('customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
    Route::patch('customers/{id}', [CustomerController::class, 'patch'])->name('customers.patch');

    Route::apiResource('medications', MedicationController::class)->parameters(['medications' => 'id'])->except('update');
    Route::put('medications/{id}', [MedicationController::class, 'update'])->name('medications.update');
    Route::patch('medications/{id}', [MedicationController::class, 'patch'])->name('medications.patch');

    Route::apiResource('orders', OrderController::class)->parameters(['orders' => 'id'])->except('update');
    Route::put('orders/{id}', [OrderController::class, 'update'])->name('orders.update');
    Route::patch('orders/{id}', [OrderController::class, 'patch'])->name('orders.patch');

    Route::apiResource('order-items', OrderItemController::class)->parameters(['order-items' => 'id'])->except('update');
    Route::put('order-items/{id}', [OrderItemController::class, 'update'])->name('order-items.update');
    Route::patch('order-items/{id}', [OrderItemController::class, 'patch'])->name('order-items.patch');

    Route::apiResource('alerts', AlertController::class)->parameters(['alerts' => 'id'])->except('update');
    Route::put('alerts/{id}', [AlertController::class, 'update'])->name('alerts.update');
    Route::patch('alerts/{id}', [AlertController::class, 'patch'])->name('alerts.patch');
});
