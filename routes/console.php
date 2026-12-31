<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Scheduler must be running on a persistent server. The command also uses a private file lock.
\Illuminate\Support\Facades\Schedule::command('apotek:backup')
    ->dailyAt('02:00')->timezone(config('app.timezone'));
