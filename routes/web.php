<?php

use App\Http\Controllers\CheckController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\JoinController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::get('join/{token}', JoinController::class)->name('events.join');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [EventController::class, 'index'])->name('dashboard');
    Route::post('events', [EventController::class, 'store'])->name('events.store');
    Route::get('events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::patch('events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::delete('events/{event}', [EventController::class, 'destroy'])->name('events.destroy');
    Route::post('events/{event}/invite', [EventController::class, 'rotateInvite'])->name('events.invite.rotate');
    Route::delete('events/{event}/members/{user}', [EventController::class, 'removeMember'])->name('events.members.destroy');

    Route::post('events/{event}/checks', [CheckController::class, 'store'])->name('events.checks.store');
    Route::patch('events/{event}/checks/{check}', [CheckController::class, 'update'])->name('events.checks.update');
    Route::delete('events/{event}/checks/{check}', [CheckController::class, 'destroy'])->name('events.checks.destroy');
});

require __DIR__.'/settings.php';
