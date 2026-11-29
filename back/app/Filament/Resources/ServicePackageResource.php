<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ServicePackageResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\QuoteCatalogItem;
use App\Models\ServicePackage;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ServicePackageResource extends Resource
{
    protected static ?string $model = ServicePackage::class;

    protected static ?string $navigationLabel = 'კომპლექტაციები';

    protected static ?string $modelLabel = 'კომპლექტაცია';

    protected static ?string $pluralModelLabel = 'კომპლექტაციები';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 15;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('ძირითადი ინფორმაცია')->schema([
                Select::make('service_id')->label('სერვისი')->relationship('service', 'name')->searchable()->preload()->required()->live(),
                TextInput::make('slug')->label('Slug')->required()->unique(ignoreRecord: true),
                TextInput::make('title')->label('ქართული სათაური')->required(),
                Textarea::make('description')->label('ქართული აღწერა')->rows(3)->required(),
                TextInput::make('translations.fields.title.en')->label('English title'),
                TextInput::make('translations.fields.title.ru')->label('Русский заголовок'),
                Textarea::make('translations.fields.description.en')->label('English description')->rows(3),
                Textarea::make('translations.fields.description.ru')->label('Русское описание')->rows(3),
            ])->columns(2),
            Section::make('ფასი და პირობები')->schema([
                Select::make('price_status')->label('ფასის სტატუსი')->options([
                    ServicePackage::PRICE_FIXED => 'ფიქსირებული',
                    ServicePackage::PRICE_FROM => 'დან',
                    ServicePackage::PRICE_QUOTE => 'ინდივიდუალური შეთავაზება',
                ])->required()->default(ServicePackage::PRICE_FROM),
                TextInput::make('display_price')->label('საჯარო ფასი')->numeric()->minValue(0)->prefix('₾'),
                TextInput::make('currency')->default('GEL')->required()->maxLength(3),
                TextInput::make('sort_order')->label('რიგითობა')->numeric()->default(0),
                Toggle::make('inclusions.installation')->label('მონტაჟი შედის'),
                Toggle::make('inclusions.cabling')->label('კაბელი შედის'),
                Toggle::make('inclusions.transport')->label('ტრანსპორტი შედის'),
                Toggle::make('inclusions.tax')->label('გადასახადი შედის'),
                Toggle::make('is_published')->label('გამოქვეყნებული')->default(true),
                Toggle::make('noindex')->label('Noindex')->default(false),
            ])->columns(4),
            Section::make('კომპონენტები')->schema([
                Repeater::make('items')->relationship()->schema([
                    Select::make('quote_catalog_item_id')->label('კატალოგის პოზიცია')
                        ->options(fn (Get $get): array => QuoteCatalogItem::query()->where('is_active', true)
                            ->when($get('../../service_id'), fn ($query, $serviceId) => $query->where('service_id', $serviceId))
                            ->orderBy('name')->get()->mapWithKeys(fn (QuoteCatalogItem $item): array => [
                                $item->getKey() => trim("{$item->name} {$item->brand} {$item->model}"),
                            ])->all())
                        ->searchable()->required()->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                    TextInput::make('quantity')->label('რაოდენობა')->numeric()->minValue(0.01)->default(1)->required(),
                    TextInput::make('unit')->label('ერთეული')->default('ც')->required(),
                    TextInput::make('sort_order')->label('რიგითობა')->numeric()->default(0),
                ])->columns(4)->orderColumn('sort_order')->defaultItems(0),
            ]),
            Section::make('SEO')->schema([
                TextInput::make('seo_title')->label('SEO title'),
                Textarea::make('seo_description')->label('SEO description')->rows(3),
                TextInput::make('warranty')->label('გარანტიის ტექსტი'),
                TextInput::make('availability')->label('ხელმისაწვდომობის ტექსტი'),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('service.name')->label('სერვისი')->sortable()->searchable(),
            TextColumn::make('title')->label('კომპლექტაცია')->sortable()->searchable(),
            TextColumn::make('price_status')->label('ფასის სტატუსი')->badge(),
            TextColumn::make('display_price')->label('ფასი')->money('GEL')->sortable(),
            TextColumn::make('items_count')->counts('items')->label('კომპონენტები'),
            IconColumn::make('is_published')->label('გამოქვეყნებული')->boolean(),
        ])->filters([
            SelectFilter::make('service_id')->label('სერვისი')->relationship('service', 'name'),
        ])->defaultSort('sort_order')->recordActions([EditAction::make()])->toolbarActions([
            BulkActionGroup::make([DeleteBulkAction::make()]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServicePackages::route('/'),
            'create' => Pages\CreateServicePackage::route('/create'),
            'edit' => Pages\EditServicePackage::route('/{record}/edit'),
        ];
    }
}
