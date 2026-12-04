<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\MedicationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderItemController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// El inicio de sesión valida las credenciales y la renovación comprueba el token recibido.
Route::post('login', [UserController::class, 'login'])->name('login');
Route::post('refresh', [UserController::class, 'refresh'])->name('refresh');

Route::middleware('auth:api')->group(function () {
    Route::middleware('admin')->group(function () {
        Route::get('roles', [RolePermissionController::class, 'roles'])->name('roles.index');
        Route::get('permissions', [RolePermissionController::class, 'permissions'])->name('permissions.index');
        Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
            ->name('roles.permissions.update');
    });

    Route::middleware('permission:users.manage')->group(function () {
        Route::get('users/customer-options', [UserController::class, 'customerOptions'])
            ->name('users.customer-options');
        Route::apiResource('users', UserController::class)->parameters(['users' => 'id'])->except('update');
        Route::put('users/{id}', [UserController::class, 'update'])->name('users.update');
        Route::patch('users/{id}', [UserController::class, 'patch'])->name('users.patch');
    });

    // El cliente puede consultar y exportar sus compras. El servicio limita ambas operaciones a sus pedidos.
    Route::middleware('permission:operations.read,orders.own.read')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/export', [OrderController::class, 'export'])->name('orders.export');
        Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show');
    });

    Route::middleware('permission:operations.read')->group(function () {
        Route::get('medications/search', [MedicationController::class, 'search']);

        Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers/{id}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('medications', [MedicationController::class, 'index'])->name('medications.index');
        Route::get('medications/{id}', [MedicationController::class, 'show'])->name('medications.show');
        Route::get('order-items', [OrderItemController::class, 'index'])->name('order-items.index');
        Route::get('order-items/{id}', [OrderItemController::class, 'show'])->name('order-items.show');
        Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
        Route::get('alerts/{id}', [AlertController::class, 'show'])->name('alerts.show');
    });

    Route::middleware('permission:operations.write')->group(function () {
        Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('customers/{id}', [CustomerController::class, 'update'])->name('customers.update');
        Route::patch('customers/{id}', [CustomerController::class, 'patch'])->name('customers.patch');

        Route::post('medications', [MedicationController::class, 'store'])->name('medications.store');
        Route::put('medications/{id}', [MedicationController::class, 'update'])->name('medications.update');
        Route::patch('medications/{id}', [MedicationController::class, 'patch'])->name('medications.patch');

        Route::post('orders', [OrderController::class, 'store'])->name('orders.store');
        Route::put('orders/{id}', [OrderController::class, 'update'])->name('orders.update');
        Route::patch('orders/{id}', [OrderController::class, 'patch'])->name('orders.patch');

        Route::post('order-items', [OrderItemController::class, 'store'])->name('order-items.store');
        Route::put('order-items/{id}', [OrderItemController::class, 'update'])->name('order-items.update');
        Route::patch('order-items/{id}', [OrderItemController::class, 'patch'])->name('order-items.patch');
    });

    Route::middleware('permission:operations.delete')->group(function () {
        Route::delete('customers/{id}', [CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::delete('medications/{id}', [MedicationController::class, 'destroy'])->name('medications.destroy');
        Route::delete('orders/{id}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::delete('order-items/{id}', [OrderItemController::class, 'destroy'])->name('order-items.destroy');
    });

    // Enviar un aviso y corregir el historial de entregas requieren permisos independientes.
    Route::middleware('permission:alerts.send')->group(function () {
        Route::post('alerts/send', [AlertController::class, 'send']);
    });

    Route::middleware('permission:alerts.manage')->group(function () {
        Route::post('alerts', [AlertController::class, 'store'])->name('alerts.store');
        Route::put('alerts/{id}', [AlertController::class, 'update'])->name('alerts.update');
        Route::patch('alerts/{id}', [AlertController::class, 'patch'])->name('alerts.patch');
        Route::delete('alerts/{id}', [AlertController::class, 'destroy'])->name('alerts.destroy');
    });
});
