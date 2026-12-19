<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Portal\AccountController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Tech\AuthController;
use App\Http\Controllers\Tech\JobListController;
use App\Http\Middleware\EnsureCustomer;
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

// Online deposits.
Route::get('/pay/{payment:token}', [PaymentController::class, 'show'])->name('payments.show');
Route::get('/pay/test/{payment:token}', [PaymentController::class, 'fake'])->name('payments.fake');
Route::post('/pay/test/{payment:token}', [PaymentController::class, 'fakePay'])->name('payments.fake.pay');
Route::post('/webhooks/paymongo', [PaymentController::class, 'paymongoWebhook'])->name('webhooks.paymongo');

// Customer portal.
Route::prefix('account')->name('portal.')->group(function () {
    Route::view('login', 'portal.login')->name('login');
    Route::get('link/{customer}', [AccountController::class, 'link'])->middleware('signed')->name('link');

    Route::middleware(EnsureCustomer::class)->group(function () {
        Route::get('/', [AccountController::class, 'show'])->name('account');
        Route::post('reminders', [AccountController::class, 'updateReminders'])->name('reminders');
        Route::post('logout', [AccountController::class, 'logout'])->name('logout');
    });
});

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
