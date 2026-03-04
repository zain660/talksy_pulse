<?php

use Illuminate\Support\Facades\Route;
use TalksyPulse\Chat\Http\Controllers\MessengerController;

Route::get('/', [MessengerController::class , 'index'])->name('messenger.index');
Route::get('/conversation/{conversation}', [MessengerController::class , 'show'])->name('messenger.show');
