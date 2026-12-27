<?php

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
        \App\Models\ApiAccessLog::class,
        \App\Models\WebhookDelivery::class,
    ],
])->daily();
