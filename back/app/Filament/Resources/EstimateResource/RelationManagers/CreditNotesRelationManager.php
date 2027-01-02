<?php

namespace App\Filament\Resources\EstimateResource\RelationManagers;

use App\Models\Estimate;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CreditNotesRelationManager extends RelationManager
{
    protected static string $relationship = 'creditNotes';

    protected static ?string $title = 'კრედიტ-ნოტები';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('credit_note_number')->label('ნომერი')->disabled()->dehydrated(false)->visibleOn('edit'),
            TextInput::make('amount')->label('თანხა')->prefix('₾')->numeric()->step(0.01)->required()->rules(Estimate::LEDGER_AMOUNT_RULES),
            DateTimePicker::make('issued_at')->label('გამოცემის დრო')->default(now())->required(),
            Textarea::make('reason')->label('მიზეზი')->required()->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('credit_note_number')->label('ნომერი')->searchable(),
                TextColumn::make('issued_at')->label('თარიღი')->dateTime()->sortable(),
                TextColumn::make('amount')->label('თანხა')->money('GEL')->sortable(),
                TextColumn::make('status')->label('სტატუსი')->badge(),
                TextColumn::make('reason')->label('მიზეზი')->limit(80),
                TextColumn::make('creator.name')->label('შექმნა')->placeholder('სისტემა'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('კრედიტ-ნოტის დამატება')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id()]),
            ])
            ->recordActions([
                Action::make('void')
                    ->authorize('update')
                    ->label('გაუქმება')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn ($record): bool => $record->status === 'issued')
                    ->requiresConfirmation()
                    ->action(fn ($record) => $record->update([
                        'status' => 'void',
                        'voided_at' => now(),
                    ])),
            ])
            ->defaultSort('issued_at', 'desc');
    }
}
