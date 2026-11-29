<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('catalog:notify-low-stock --threshold=5')
    ->dailyAt('09:00')
    ->timezone('Asia/Tbilisi')
    ->withoutOverlapping();
