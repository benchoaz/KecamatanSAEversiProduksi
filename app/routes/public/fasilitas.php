<?php

use App\Http\Controllers\Public\FacilityPublicController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Facility Borrowing Routes (/fasilitas)
|--------------------------------------------------------------------------
*/

Route::prefix('fasilitas')->name('public.fasilitas.')->group(function () {
    Route::get('/', [FacilityPublicController::class, 'index'])->name('index');
    Route::get('/ajukan', [FacilityPublicController::class, 'apply'])->name('apply.general');
    Route::post('/ajukan', [FacilityPublicController::class, 'store'])
        ->middleware(['public.lockdown', 'throttle:5,1'])
        ->name('store');

    Route::match(['get', 'post'], '/lacak', [FacilityPublicController::class, 'track'])
        ->middleware('throttle:15,1')
        ->name('track');
    Route::post('/lacak/batal', [FacilityPublicController::class, 'selfCancel'])
        ->middleware('throttle:15,1')
        ->name('self-cancel');
    Route::get('/lacak/pdf', [FacilityPublicController::class, 'downloadPermit'])
        ->middleware('throttle:15,1')
        ->name('download-pdf');

    Route::get('/verifikasi/{uuid}', [FacilityPublicController::class, 'verifyQr'])
        ->whereUuid('uuid')
        ->middleware('throttle:30,1')
        ->name('verify');

    Route::get('/{slug}/jadwal', [FacilityPublicController::class, 'scheduleJson'])
        ->middleware('throttle:30,1')
        ->name('schedule');
    Route::get('/{slug}/cek-slot', [FacilityPublicController::class, 'checkSlot'])
        ->middleware('throttle:30,1')
        ->name('check-slot');
    Route::get('/{slug}/ajukan', [FacilityPublicController::class, 'apply'])->name('apply');
    Route::get('/{slug}', [FacilityPublicController::class, 'show'])->name('show');
});
