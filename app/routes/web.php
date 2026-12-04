<?php

use Illuminate\Support\Facades\Route;

// Las rutas sirven la misma plantilla Blade. Vue muestra la pantalla que corresponde a la URL.
Route::view('/', 'pharmacovigilance');
Route::view('/pharmacovigilance/login', 'pharmacovigilance')->name('pharmacovigilance.login');
Route::view('/pharmacovigilance/orders', 'pharmacovigilance')->name('pharmacovigilance.orders');
Route::view('/pharmacovigilance/customers', 'pharmacovigilance')->name('pharmacovigilance.customers');
Route::view('/pharmacovigilance/medications', 'pharmacovigilance')->name('pharmacovigilance.medications');
Route::redirect('/pharmacovigilance/manage-orders', '/pharmacovigilance/orders')
    ->name('pharmacovigilance.manage-orders');
Route::view('/pharmacovigilance/my-orders', 'pharmacovigilance')->name('pharmacovigilance.my-orders');
Route::view('/pharmacovigilance/users', 'pharmacovigilance')->name('pharmacovigilance.users');
