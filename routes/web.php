<?php

use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Tech\AuthController;
use App\Http\Controllers\Tech\JobListController;
use App\Http\Middleware\EnsureTechnician;
use App\Livewire\TechJob;
use App\Models\Quote;
use App\Models\ServiceType;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $services = ServiceType::active()
        ->withMin('basePrices', 'amount')
        ->get();

    return view('welcome', compact('services'));
})->name('home');

// Customer links sent by SMS.
Route::get('/quote/{quote:token}', fn (Quote $quote) => view('quote', compact('quote')))->name('quote.show');
Route::get('/receipt/{job:token}', ReceiptController::class)->name('receipt.show');

// Technician mobile view.
Route::prefix('tech')->name('tech.')->group(function () {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.store');

    Route::middleware(['auth', EnsureTechnician::class])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', JobListController::class)->name('jobs');
        Route::get('jobs/{job}', fn (\App\Models\JobOrder $job) => view('tech.job', compact('job')))->name('job');
    });
});
