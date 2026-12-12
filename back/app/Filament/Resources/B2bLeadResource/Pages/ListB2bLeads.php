<?php

namespace App\Filament\Resources\B2bLeadResource\Pages;

use App\Filament\Pages\B2bOutreachSettingsPage;
use App\Filament\Resources\B2bLeadResource;
use App\Support\Outreach\B2bLeadCsvImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListB2bLeads extends ListRecords
{
    protected static string $resource = B2bLeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadCsvTemplate')
                ->label('CSV შაბლონი')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function (): StreamedResponse {
                    return response()->streamDownload(function (): void {
                        echo "\xEF\xBB\xBF";
                        echo "company_name,email,category\n";
                        echo "შპს ალფა ლოჯისტიკსი,info@alpha-example.ge,საწყობი\n";
                        echo "კაფე ვერანდა,manager@veranda-example.ge,კაფე / რესტორანი\n";
                    }, 'b2b-leads-template.csv', [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                    ]);
                }),
            Action::make('importCsv')
                ->label('CSV იმპორტი')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('info')
                ->modalHeading('B2B ლიდების მასობრივი იმპორტი (CSV)')
                ->modalDescription('ატვირთეთ UTF-8 CSV ფაილი სვეტებით: company_name, email, category. დუბლიკატი ელფოსტები ავტომატურად გამოიტოვება.')
                ->modalSubmitActionLabel('იმპორტის დაწყება')
                ->schema([
                    FileUpload::make('csv_file')
                        ->label('CSV ფაილი')
                        ->disk('local')
                        ->directory('b2b-imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->maxSize(5120)
                        ->required(),
                ])
                ->action(function (array $data, B2bLeadCsvImporter $importer): void {
                    $relativePath = (string) ($data['csv_file'] ?? '');
                    if ($relativePath === '' || ! Storage::disk('local')->exists($relativePath)) {
                        Notification::make()
                            ->title('CSV ფაილი ვერ მოიძებნა')
                            ->danger()
                            ->send();

                        return;
                    }

                    $fullPath = Storage::disk('local')->path($relativePath);

                    try {
                        $result = $importer->importFromPath($fullPath);

                        Notification::make()
                            ->title("იმპორტი დასრულდა: დაემატა {$result['imported']} კონტაქტი")
                            ->body("გამოტოვებული დუბლიკატები: {$result['skipped_duplicates']} · არასწორი სტრიქონები: {$result['invalid']}")
                            ->color($result['imported'] > 0 ? 'success' : 'warning')
                            ->send();
                    } catch (RuntimeException $exception) {
                        Notification::make()
                            ->title('CSV იმპორტი ვერ შესრულდა')
                            ->body($exception->getMessage())
                            ->danger()
                            ->send();
                    } finally {
                        Storage::disk('local')->delete($relativePath);
                    }
                }),
            Action::make('outreachSettings')
                ->label('შაბლონები, SMTP და DNS')
                ->icon('heroicon-o-envelope-open')
                ->color('gray')
                ->url(fn (): string => B2bOutreachSettingsPage::getUrl()),
            CreateAction::make()->label('ლიდის დამატება'),
        ];
    }
}
