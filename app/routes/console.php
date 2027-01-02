<?php

use App\Models\ApiAccessLog;
use App\Models\WebhookDelivery;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Auto-prune API access logs (>30d) & webhook delivery logs (>14d) daily
Schedule::command('model:prune', [
    '--model' => [
        ApiAccessLog::class,
        WebhookDelivery::class,
    ],
])->daily();

// Pengingat H-1 Peminjaman Fasilitas (08:00 WIB setiap hari)
Schedule::command('facility:send-reminders')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
