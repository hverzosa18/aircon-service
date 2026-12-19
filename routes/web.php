<?php

use App\Models\ServiceType;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $services = ServiceType::active()
        ->withMin('basePrices', 'amount')
        ->get();

    return view('welcome', compact('services'));
})->name('home');
