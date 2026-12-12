<?php

namespace App\Filament\Resources;

use App\Filament\Resources\B2bLeadResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\B2bLead;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class B2bLeadResource extends Resource
{
    protected static ?string $model = B2bLead::class;

    protected static ?string $navigationLabel = 'B2B Leads';

    protected static ?string $modelLabel = 'B2B ლიდი';

    protected static ?string $pluralModelLabel = 'B2B Leads';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?int $navigationSort = 20;

    public static function getNavigationBadge(): ?string
    {
        $due = B2bLead::query()->dueForOutreach()->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'info';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('კომპანიის საკონტაქტო მონაცემები')
                ->schema([
                    TextInput::make('company_name')
                        ->label('კომპანიის დასახელება')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('email')
                        ->label('ელფოსტა')
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    TextInput::make('category')
                        ->label('სფერო / კატეგორია')
                        ->datalist(B2bLead::categorySuggestions())
                        ->placeholder('მაგ: საწყობი, მაღაზია, კაფე, ავტოსერვისი')
                        ->maxLength(255),
                ])
                ->columns(3),

            Section::make('დაგზავნის სტატუსი და ეტაპი')
                ->schema([
                    Select::make('step')
                        ->label('გაგზავნის ეტაპი')
                        ->options(B2bLead::stepLabels())
                        ->default(0)
                        ->required(),
                    Select::make('status')
                        ->label('სტატუსი')
                        ->options(B2bLead::statusLabels())
                        ->default(B2bLead::STATUS_DRAFT)
                        ->required(),
                    DateTimePicker::make('last_sent_at')
                        ->label('ბოლო წერილის დრო')
                        ->timezone('Asia/Tbilisi')
                        ->nullable(),
                    Textarea::make('last_error')
                        ->label('ბოლო Bounce / შეცდომა')
                        ->disabled()
                        ->rows(3)
                        ->visible(fn (?B2bLead $record): bool => filled($record?->last_error))
                        ->columnSpanFull(),
                ])
                ->columns(3),
            Section::make('წერილის მონახაზი')
                ->description('გადაამოწმეთ წყარო და ტექსტი. გასაგზავნ რიგში დასამატებლად სტატუსი შეცვალეთ აქტიურზე.')
                ->schema([
                    TextInput::make('source_url')->label('წყაროს ბმული')->url()->maxLength(2048),
                    TextInput::make('draft_subject')->label('წერილის სათაური')->maxLength(255)->requiredWith('draft_body'),
                    Textarea::make('draft_body')->label('წერილის ტექსტი')->rows(8)->maxLength(12000)->requiredWith('draft_subject'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('company_name')
                    ->label('კომპანია')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('ელფოსტა')
                    ->searchable()
                    ->copyable(),
                TextColumn::make('category')
                    ->label('სფერო')
                    ->searchable()
                    ->badge()
                    ->color('gray')
                    ->placeholder('—'),
                TextColumn::make('step')
                    ->label('ეტაპი')
                    ->formatStateUsing(fn (int $state): string => B2bLead::stepLabels()[$state] ?? (string) $state)
                    ->badge()
                    ->color(fn (int $state): string => match ($state) {
                        0 => 'gray',
                        1, 2, 3 => 'info',
                        default => 'success',
                    })
                    ->sortable(),
                TextColumn::make('status')
                    ->label('სტატუსი')
                    ->formatStateUsing(fn (string $state): string => B2bLead::statusLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        B2bLead::STATUS_ACTIVE => 'info',
                        B2bLead::STATUS_REPLIED => 'success',
                        B2bLead::STATUS_COMPLETED => 'gray',
                        B2bLead::STATUS_BOUNCED => 'danger',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('last_sent_at')
                    ->label('ბოლო გაგზავნა')
                    ->dateTime('Y-m-d H:i', timezone: 'Asia/Tbilisi')
                    ->placeholder('ჯერ არ გაგზავნილა')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('სტატუსი')
                    ->options(B2bLead::statusLabels()),
                SelectFilter::make('step')
                    ->label('ეტაპი')
                    ->options(B2bLead::stepLabels()),
                SelectFilter::make('category')
                    ->label('სფერო')
                    ->options(fn (): array => B2bLead::query()
                        ->whereNotNull('category')
                        ->where('category', '!=', '')
                        ->distinct()
                        ->orderBy('category')
                        ->pluck('category', 'category')
                        ->all()),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('activate')
                    ->label('გააქტიურება')
                    ->icon('heroicon-o-play')
                    ->color('primary')
                    ->visible(fn (B2bLead $record): bool => $record->status === B2bLead::STATUS_DRAFT)
                    ->action(function (B2bLead $record): void {
                        $record->forceFill(['status' => B2bLead::STATUS_ACTIVE])->save();

                        Notification::make()
                            ->title("{$record->company_name} — გააქტიურებულია")
                            ->body('კონტაქტი ჩაერთო ავტომატური დაგზავნის განრიგში.')
                            ->success()
                            ->send();
                    }),
                Action::make('markReplied')
                    ->label('უპასუხა')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (B2bLead $record): bool => $record->status !== B2bLead::STATUS_REPLIED)
                    ->action(function (B2bLead $record): void {
                        $record->markReplied();

                        Notification::make()
                            ->title("{$record->company_name} — მონიშნულია როგორც Replied")
                            ->body('ამ კონტაქტს მომდევნო Follow-up წერილები აღარ გაეგზავნება.')
                            ->success()
                            ->send();
                    }),
                EditAction::make()->label('რედაქტირება'),
                DeleteAction::make()
                    ->label('წაშლა')
                    ->requiresConfirmation(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activateSelected')
                        ->label('არჩეულების გააქტიურება (Active)')
                        ->icon('heroicon-o-play')
                        ->color('primary')
                        ->action(function (Collection $records): void {
                            $count = 0;
                            $records->each(function (B2bLead $lead) use (&$count): void {
                                if ($lead->status === B2bLead::STATUS_DRAFT) {
                                    $lead->forceFill(['status' => B2bLead::STATUS_ACTIVE])->save();
                                    $count++;
                                }
                            });

                            Notification::make()
                                ->title("გააქტიურდა {$count} მონახაზი კონტაქტი")
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('markReplied')
                        ->label('მონიშვნა როგორც უპასუხა (Replied)')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->action(function (Collection $records): void {
                            $count = 0;
                            $records->each(function (B2bLead $lead) use (&$count): void {
                                $lead->markReplied();
                                $count++;
                            });

                            Notification::make()
                                ->title("სტატუსი Replied მიენიჭა {$count} ჩანაწერს")
                                ->success()
                                ->send();
                        }),
                    DeleteBulkAction::make()
                        ->label('არჩეული ლიდების წაშლა')
                        ->requiresConfirmation(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListB2bLeads::route('/'),
            'create' => Pages\CreateB2bLead::route('/create'),
            'edit' => Pages\EditB2bLead::route('/{record}/edit'),
        ];
    }
}
