<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\Supplier;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $navigationLabel = 'მომწოდებლები';

    protected static ?string $modelLabel = 'მომწოდებელი';

    protected static ?string $pluralModelLabel = 'მომწოდებლები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?int $navigationSort = 17;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('მომწოდებლის ინფორმაცია')->schema([
                TextInput::make('name')->label('დასახელება')->required()->unique(ignoreRecord: true),
                TextInput::make('contact_person')->label('საკონტაქტო პირი'),
                TextInput::make('phone')->label('ტელეფონი')->tel(),
                TextInput::make('email')->label('ელფოსტა')->email(),
                TextInput::make('website')->label('ვებგვერდი')->url(),
                Toggle::make('is_active')->label('აქტიური')->default(true),
                Textarea::make('notes')->label('შენიშვნა')->rows(4)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('მომწოდებელი')->searchable()->sortable(),
            TextColumn::make('contact_person')->label('საკონტაქტო პირი')->searchable(),
            TextColumn::make('phone')->label('ტელეფონი'),
            TextColumn::make('email')->label('ელფოსტა')->searchable(),
            TextColumn::make('website')
                ->label('ვებგვერდი')
                ->url(fn (Supplier $record): ?string => $record->website ?: null, shouldOpenInNewTab: true)
                ->color('primary')
                ->limit(35),
            TextColumn::make('catalog_items_count')->counts('catalogItems')->label('პოზიციები'),
            TextColumn::make('offers_count')->counts('offers')->label('შეთავაზებები'),
            IconColumn::make('is_active')->label('აქტიური')->boolean(),
        ])->recordActions([EditAction::make()])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
