<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactLeadResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\ContactLead;
use App\Models\Estimate;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ContactLeadResource extends Resource
{
    protected static ?string $model = ContactLead::class;

    protected static ?string $navigationLabel = 'მოთხოვნები';

    protected static ?string $modelLabel = 'მოთხოვნა';

    protected static ?string $pluralModelLabel = 'მოთხოვნები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    /** @return array<string, string> */
    private static function statusOptions(): array
    {
        return [
            'new' => 'ახალი',
            'contacted' => 'დაკავშირებული',
            'qualified' => 'კვალიფიცირებული',
            'won' => 'წარმატებული',
            'lost' => 'დაკარგული',
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('სრული სახელი')->disabled(),
            TextInput::make('first_name')->label('სახელი')->disabled(),
            TextInput::make('last_name')->label('გვარი')->disabled(),
            TextInput::make('company')->label('კომპანია')->disabled(),
            TextInput::make('phone')->label('ტელეფონი')->disabled(),
            TextInput::make('email')->label('ელფოსტა')->disabled(),
            TextInput::make('address')->label('ქალაქი / მისამართი')->disabled(),
            TextInput::make('service')->label('სერვისი')->disabled(),
            TextInput::make('service_slug')->label('სერვისის კოდი')->disabled(),
            TextInput::make('project_size')->label('პროექტის ზომა')->disabled(),
            TextInput::make('property_type')->label('ობიექტის ტიპი')->disabled(),
            TextInput::make('source')->label('წყარო')->disabled(),
            Placeholder::make('linked_estimates')
                ->label('დაკავშირებული შეთავაზებები და ინვოისები')
                ->visible(fn (): bool => EstimateResource::canViewAny())
                ->content(fn (?ContactLead $record): array => $record?->estimates()
                    ->latest()
                    ->get()
                    ->filter(fn (Estimate $estimate): bool => EstimateResource::canView($estimate))
                    ->map(fn (Estimate $estimate): string => $estimate->estimate_number
                        .' · '.$estimate->payment_status)
                    ->all() ?? [])
                ->listWithLineBreaks(),
            Textarea::make('details')
                ->label('დინამიური ველები')
                ->formatStateUsing(function ($state): string {
                    $lines = collect($state ?? [])
                        ->filter(fn ($detail): bool => is_array($detail))
                        ->map(function (array $detail): string {
                            $label = trim((string) ($detail['label'] ?? $detail['key'] ?? 'ველი'));
                            $value = trim((string) ($detail['value'] ?? ''));

                            return $value === '' ? '' : $label.': '.$value;
                        })
                        ->filter()
                        ->values()
                        ->all();

                    return $lines ? implode(PHP_EOL, $lines) : '—';
                })
                ->disabled()
                ->dehydrated(false)
                ->rows(6),
            Textarea::make('message')->label('შეტყობინება')->disabled()->rows(8),
            Textarea::make('package_snapshot')
                ->label('არჩეული კომპლექტაციის snapshot')
                ->formatStateUsing(fn ($state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—')
                ->disabled()->dehydrated(false)->rows(12),
            Textarea::make('calculation_snapshot')
                ->label('კალკულაციისა და მომხმარებლის პარამეტრები')
                ->formatStateUsing(fn ($state): string => $state ? json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—')
                ->disabled()->dehydrated(false)->rows(12),
            Placeholder::make('attachments_list')
                ->label('ატვირთული ფოტოები')
                ->content(fn (?ContactLead $record): string => $record?->attachments->map(fn ($file): string => $file->original_name.' ('.number_format($file->size / 1024, 1).' KB)')->implode(', ') ?: '—'),
            Select::make('status')
                ->label('სტატუსი')
                ->options(self::statusOptions())
                ->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Keep the sales inbox fresh without requiring a WebSocket daemon.
            // This remains reliable on the current single-server deployment and
            // can be replaced by Echo/Reverb when that infrastructure is enabled.
            ->poll('30s')
            ->columns([
                TextColumn::make('created_at')
                    ->label('თარიღი')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('სახელი')
                    ->formatStateUsing(
                        fn ($record) => $record->name ?: trim($record->first_name.' '.$record->last_name),
                    )
                    ->searchable(['name', 'first_name', 'last_name']),
                TextColumn::make('phone')->label('ტელეფონი')->searchable(),
                TextColumn::make('address')->label('მისამართი')->searchable()->toggleable(),
                TextColumn::make('email')->label('ელფოსტა')->searchable()->toggleable(),
                TextColumn::make('service')->label('სერვისი'),
                TextColumn::make('landing_page')
                    ->label('საწყისი გვერდი')
                    ->state(fn (ContactLead $record): ?string => collect($record->details ?? [])
                        ->firstWhere('key', 'attribution_landing_page')['value'] ?? null)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('servicePackage.title')->label('კომპლექტაცია')->placeholder('—')->toggleable(),
                TextColumn::make('priority')
                    ->label('პრიორიტეტი')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'high' => 'მაღალი',
                        'medium' => 'საშუალო',
                        default => 'სტანდარტული',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'high' => 'danger',
                        'medium' => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('lead_score')->label('ქულა')->numeric()->sortable(),
                TextColumn::make('status')
                    ->label('სტატუსი')
                    ->formatStateUsing(fn (string $state): string => self::statusOptions()[$state] ?? $state)
                    ->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(self::statusOptions()),
                SelectFilter::make('priority')->options([
                    'high' => 'მაღალი',
                    'medium' => 'საშუალო',
                    'normal' => 'სტანდარტული',
                ]),
            ])
            ->recordActions([
                EditAction::make()->label('ნახვა / სტატუსი'),
                DeleteAction::make()->label('წაშლა'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('markContacted')
                        ->label('დაკავშირებულად მონიშვნა')
                        ->action(
                            fn (Collection $records) => $records->each->update([
                                'status' => 'contacted',
                            ]),
                        ),
                    DeleteBulkAction::make()->label('არჩეული მოთხოვნების წაშლა'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContactLeads::route('/'),
            'edit' => Pages\EditContactLead::route('/{record}/edit'),
        ];
    }
}
