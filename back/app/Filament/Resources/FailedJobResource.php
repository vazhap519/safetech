<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FailedJobResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\FailedJob;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Throwable;

class FailedJobResource extends Resource
{
    protected static ?string $model = FailedJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?string $navigationLabel = 'ჩავარდნილი ჯობები';

    protected static ?string $modelLabel = 'ჩავარდნილი ჯობი';

    protected static ?string $pluralModelLabel = 'ჩავარდნილი ჯობები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::System;

    protected static ?int $navigationSort = 95;

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = FailedJob::query()->count();

            return $count > 0 ? (string) $count : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('job_name')
                    ->label('ჯობი')
                    ->state(fn (FailedJob $record): string => $record->jobDisplayName())
                    ->weight('medium')
                    ->wrap(),
                TextColumn::make('queue')
                    ->label('რიგი')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('connection')
                    ->label('კავშირი')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('exception_summary')
                    ->label('შეცდომის მიზეზი')
                    ->state(fn (FailedJob $record): string => $record->exceptionHeadline())
                    ->limit(100)
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('exception', 'like', "%{$search}%")
                        ->orWhere('payload', 'like', "%{$search}%")),
                TextColumn::make('failed_at')
                    ->label('დრო')
                    ->dateTime('d.m.Y H:i:s', timezone: 'Asia/Tbilisi')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('queue')
                    ->label('რიგი')
                    ->options(fn (): array => FailedJob::query()
                        ->distinct()
                        ->orderBy('queue')
                        ->pluck('queue', 'queue')
                        ->all()),
            ])
            ->defaultSort('failed_at', 'desc')
            ->recordActions([
                Action::make('inspect')
                    ->label('დეტალები')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (FailedJob $record): string => $record->jobDisplayName())
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('დახურვა')
                    ->modalContent(fn (FailedJob $record): View => view(
                        'filament.modals.failed-job-exception',
                        ['record' => $record],
                    )),
                Action::make('retry')
                    ->label('თავიდან გაშვება')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('ჯობის თავიდან გაშვება')
                    ->modalDescription('დარწმუნებული ხართ, რომ გსურთ ამ ჯობის რიგში ხელახლა დაბრუნება?')
                    ->action(function (FailedJob $record): void {
                        try {
                            $target = $record->uuid ?: (string) $record->getKey();
                            $exitCode = Artisan::call('queue:retry', ['id' => [$target]]);

                            if ($exitCode === 0) {
                                Notification::make()
                                    ->title('ჯობი დაბრუნდა რიგში')
                                    ->body("{$record->jobDisplayName()} (#{$record->getKey()}) ხელახლა გაიგზავნა დასამუშავებლად.")
                                    ->success()
                                    ->send();
                            } else {
                                Notification::make()
                                    ->title('ჯობის თავიდან გაშვება ვერ მოხერხდა')
                                    ->danger()
                                    ->send();
                            }
                        } catch (Throwable $exception) {
                            Notification::make()
                                ->title('შეცდომა თავიდან გაშვებისას')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
                DeleteAction::make()
                    ->label('წაშლა')
                    ->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('retrySelected')
                        ->label('არჩეულების თავიდან გაშვება')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $ids = $records
                                ->map(fn (FailedJob $record): string => $record->uuid ?: (string) $record->getKey())
                                ->values()
                                ->all();

                            if ($ids === []) {
                                return;
                            }

                            try {
                                Artisan::call('queue:retry', ['id' => $ids]);

                                Notification::make()
                                    ->title('არჩეული ჯობები დაბრუნდა რიგში')
                                    ->body('ხელახლა გაიგზავნა '.count($ids).' ჯობი.')
                                    ->success()
                                    ->send();
                            } catch (Throwable $exception) {
                                Notification::make()
                                    ->title('შეცდომა ჯობების თავიდან გაშვებისას')
                                    ->body($exception->getMessage())
                                    ->danger()
                                    ->send();
                            }
                        }),
                    DeleteBulkAction::make()
                        ->label('არჩეულების წაშლა')
                        ->requiresConfirmation(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFailedJobs::route('/'),
        ];
    }
}
