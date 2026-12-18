<?php

use App\Support\Packages\SupplierCheck;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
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

Schedule::command('outreach:send --limit='.(int) config('outreach.daily_limit', 15))
    ->days([ConsoleSchedule::TUESDAY, ConsoleSchedule::WEDNESDAY, ConsoleSchedule::THURSDAY])
    ->at('10:30')
    ->timezone('Asia/Tbilisi')
    ->withoutOverlapping();

Artisan::command('catalog:check-supplier', function () {
    SupplierCheck::refresh();
})->purpose('Validate the approved equipment list against public supplier listings');

Schedule::command('catalog:check-supplier')
    ->dailyAt('07:15')
    ->timezone('Asia/Tbilisi')
    ->withoutOverlapping(15);
