<?php

namespace App\Filament\Resources\FailedJobResource\Pages;

use App\Filament\Resources\FailedJobResource;
use App\Models\FailedJob;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class ListFailedJobs extends ListRecords
{
    protected static string $resource = FailedJobResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retryAll')
                ->label('ყველას თავიდან გაშვება')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('ყველა ჩავარდნილი ჯობის თავიდან გაშვება')
                ->modalDescription('ყველა ჩავარდნილი ჯობი დაბრუნდება სამუშაო რიგში.')
                ->visible(fn (): bool => FailedJob::query()->exists())
                ->action(function (): void {
                    try {
                        Artisan::call('queue:retry', ['id' => ['all']]);

                        Notification::make()
                            ->title('ყველა ჯობი დაბრუნდა რიგში')
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('ჯობების თავიდან გაშვება ვერ მოხერხდა')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
            Action::make('flushAll')
                ->label('ყველას გასუფთავება')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading('ყველა ჩავარდნილი ჯობის წაშლა')
                ->modalDescription('ჩანაწერები სამუდამოდ წაიშლება failed_jobs ცხრილიდან. გამოიყენეთ მას შემდეგ, რაც შეცდომის მიზეზს შეამოწმებთ.')
                ->visible(fn (): bool => FailedJob::query()->exists())
                ->action(function (): void {
                    try {
                        Artisan::call('queue:flush');

                        Notification::make()
                            ->title('ჩავარდნილი ჯობები გასუფთავდა')
                            ->success()
                            ->send();
                    } catch (Throwable $exception) {
                        Notification::make()
                            ->title('გასუფთავება ვერ მოხერხდა')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }
}
