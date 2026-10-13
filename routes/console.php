<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('documents:prune-uploads')->hourly()->withoutOverlapping();
Schedule::command('queue:work database --queue=default --stop-when-empty --max-time=50 --timeout=610 --tries=120')
    ->everyMinute()
    ->withoutOverlapping(15);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
