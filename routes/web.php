<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditsController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', fn () => redirect()->route('generations.create'))->name('dashboard');

    Route::get('generate', [GenerationController::class, 'create'])->name('generations.create');
    Route::get('generations/estimate', [GenerationController::class, 'estimate'])->name('generations.estimate')->middleware('throttle:120,1');
    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::post('generations', [GenerationController::class, 'store'])->name('generations.store');

    Route::get('credits', [CreditsController::class, 'index'])->name('credits.index');
    Route::post('credits', [CreditsController::class, 'store'])->name('credits.store');

    Route::get('admin/report', [ReportController::class, 'index'])->name('admin.report')->middleware('can:viewAdminReport');
});

require __DIR__.'/settings.php';
