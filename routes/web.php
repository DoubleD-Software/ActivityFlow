<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::post('/logout', function () {
    session()->flush();
    return redirect()->route('login');
})->name('logout');

Volt::route('/', 'login')->name('login');
Volt::route('/view', 'view')->name('view');
Volt::route('/privacy', 'privacy')->name('privacy');
Volt::route('/flow/selection', 'selection')
    ->name('flow.selection')
    ->middleware('flow.guard');
Volt::route('/flow/fields', 'fields')
    ->name('flow.fields')
    ->middleware('flow.guard');
Volt::route('/flow/terms', 'terms')
    ->name('flow.terms')
    ->middleware('flow.guard');
