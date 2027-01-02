<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FailedJobResource;
use App\Support\DatabaseQueueHealth;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Throwable;

final class QueueHealthOverview extends BaseWidget
{
    protected ?string $heading = 'Queue / შეტყობინებების მდგომარეობა';

    protected ?string $description = 'ავტომატურად ახლდება ყოველ 30 წამში.';

    protected ?string $pollingInterval = '30s';

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $connection = (string) config('queue.default');

        if ($connection !== 'database') {
            return [
                Stat::make('Queue connection', $connection ?: 'unknown')
                    ->description('Database queue monitoring production-ზე აქტიურდება.'),
            ];
        }

        try {
            $snapshot = DatabaseQueueHealth::snapshot();
            $failedDatabase = config('queue.failed.database');
            $failedTable = (string) config('queue.failed.table', 'failed_jobs');

            $pending = $snapshot['pending'];
            $oldestSeconds = $snapshot['oldest'];
            $failed = (int) DB::connection($failedDatabase)->table($failedTable)->count();
            $staleSeconds = $snapshot['threshold'];
            $delayed = $snapshot['delayed'];

            return [
                Stat::make('რიგში სულ', $pending)
                    ->description($delayed
                        ? 'Queue დაგვიანებულია — გადაამოწმეთ worker.'
                        : 'Queue ნორმალურად მუშავდება.')
                    ->color($delayed ? 'warning' : 'success'),
                Stat::make('Failed Jobs', $failed)
                    ->description($failed > 0
                        ? 'არის ჩავარდნილი job — დააწკაპუნეთ სანახავად და სამართავად.'
                        : 'ჩავარდნილი job არ არის.')
                    ->color($failed > 0 ? 'danger' : 'success')
                    ->url(FailedJobResource::getUrl()),
                Stat::make('ლოდინის მაქსიმალური დრო', $this->formatAge($oldestSeconds))
                    ->description($oldestSeconds === null
                        ? 'გასაშვებად მზად მყოფი დავალება არ არის.'
                        : "ზღვარი: {$staleSeconds} წამი")
                    ->color($delayed ? 'warning' : 'success'),
            ];
        } catch (Throwable) {
            return [
                Stat::make('Queue monitoring', 'მიუწვდომელია')
                    ->description('Queue ცხრილების წაკითხვა ვერ მოხერხდა.')
                    ->color('danger'),
            ];
        }
    }

    private function formatAge(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        if ($seconds < 60) {
            return $seconds.' წმ';
        }

        $minutes = intdiv($seconds, 60);

        if ($minutes < 60) {
            return $minutes.' წთ';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        return $remainingMinutes > 0
            ? $hours.' სთ '.$remainingMinutes.' წთ'
            : $hours.' სთ';
    }
}
