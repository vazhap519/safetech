<?php

namespace App\Filament\Resources\EstimateResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmailDeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'emailDeliveries';

    protected static ?string $title = 'ელფოსტით გაგზავნის ისტორია';

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('მოთხოვნილი')->dateTime()->sortable(),
                TextColumn::make('recipient_email')->label('მიმღები')->searchable(),
                TextColumn::make('status')->label('სტატუსი')->badge(),
                TextColumn::make('sent_at')->label('გაგზავნილი')->dateTime()->placeholder('—'),
                TextColumn::make('creator.name')->label('გაგზავნა მოითხოვა')->placeholder('სისტემა'),
                TextColumn::make('error_message')->label('შეცდომა')->limit(80)->placeholder('—')->toggleable(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
