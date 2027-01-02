<?php

use App\Support\Catalog\IntellcomCatalog;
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

Artisan::command('catalog:sync-intellcom {--rollover-retry}', function (IntellcomCatalog $catalog) {
    try {
        $retry = (bool) $this->option('rollover-retry');
        if ($retry && ! $catalog->retryDue()) {
            return 0;
        }
        $count = $catalog->refresh($retry);
        $this->info("Intellcom: {$count} პროდუქტი. საჯარო ფასები უცვლელია.");

        return 0;
    } catch (Throwable $error) {
        $status = $error->getCode();
        if ($status === 40901) {
            $this->error('Intellcom: კატალოგი ჩამოტვირთვისას შეიცვალა. არასრული მონაცემები არ შენახულა.');

            return 1;
        }
        $this->error(in_array($status, [401, 403, 429, 503], true)
            ? "Intellcom HTTP {$status}. შეამოწმეთ წვდომა ან ლიმიტი."
            : 'Intellcom ვერ განახლდა. შეამოწმეთ ჩართვა, ინტერვალი და წყაროს მონაცემები.');

        return 1;
    }
})->purpose('Refresh the private Intellcom catalogue without changing sales prices');

Artisan::command('catalog:cache-intellcom-photos', function (IntellcomCatalog $catalog) {
    $this->info('Cached photos: '.$catalog->cachePhotos());
});

if (config('intellcom.enabled')) {
    Schedule::command('catalog:cache-intellcom-photos')->everyMinute()->withoutOverlapping(5)->runInBackground();
    Schedule::command('catalog:sync-intellcom')->cron('2,32 * * * *')->withoutOverlapping(20);
    Schedule::command('catalog:sync-intellcom --rollover-retry')
        ->cron('8,38 * * * *')
        ->when(fn (): bool => app(IntellcomCatalog::class)->retryDue())
        ->withoutOverlapping(20);
}

Schedule::command('agents:briefing')->dailyAt('09:10')->timezone('Asia/Tbilisi')->withoutOverlapping(15);
Schedule::command('agents:briefing --weekly')->weeklyOn(1, '09:15')->timezone('Asia/Tbilisi')->withoutOverlapping(15);
