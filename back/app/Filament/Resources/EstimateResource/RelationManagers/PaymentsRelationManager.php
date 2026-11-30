<?php

namespace App\Filament\Resources\EstimateResource\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'გადახდების ისტორია';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('amount')->label('თანხა')->prefix('₾')->numeric()->minValue(0.01)->required(),
            DateTimePicker::make('paid_at')->label('გადახდის დრო')->default(now())->required(),
            Select::make('method')->label('მეთოდი')->options([
                'bank_transfer' => 'საბანკო გადარიცხვა',
                'cash' => 'ნაღდი',
                'card' => 'ბარათი',
                'other' => 'სხვა',
            ])->default('bank_transfer')->required(),
            TextInput::make('reference')->label('ტრანზაქციის კოდი / დანიშნულება')->maxLength(255),
            Textarea::make('note')->label('შენიშვნა')->rows(3)->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paid_at')->label('თარიღი')->dateTime()->sortable(),
                TextColumn::make('amount')->label('თანხა')->money('GEL')->sortable(),
                TextColumn::make('method')->label('მეთოდი')->badge(),
                TextColumn::make('reference')->label('ტრანზაქცია')->placeholder('—'),
                TextColumn::make('creator.name')->label('დაამატა')->placeholder('სისტემა'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('გადახდის დამატება')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id()]),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->defaultSort('paid_at', 'desc');
    }
}
