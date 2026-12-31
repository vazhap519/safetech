<?php

namespace App\Filament\Resources\SupplierProducts\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SupplierProductForm
{
    public static function configure(Schema $schema): Schema
    {
        $read = fn (string $key, string $label) => TextInput::make($key)->label($label)->disabled()->dehydrated(false);
        $image = fn (string $key, string $directory) => FileUpload::make($key)->disk('public')
            ->directory($directory)->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->preventFilePathTampering()->maxSize(5120);

        return $schema->components([
            Section::make('მომწოდებლის მონაცემები')
                ->description('მონაცემები ბოლო სინქრონიზაციიდან. სადილერო ფასი მხოლოდ შიდა გამოყენებისთვისაა.')
                ->schema([
                    $read('external_code', 'პროდუქტის კოდი'),
                    $read('name', 'დასახელება'),
                    $read('brand', 'ბრენდი'),
                    $read('model', 'მოდელი'),
                    $read('purchase_price', 'სადილერო ფასი'),
                    $read('retail_price', 'მომწოდებლის საცალო ფასი'),
                    $read('currency', 'ვალუტა'),
                    $read('stock_label', 'ბოლო რაოდენობა'),
                    $read('warranty_days', 'მომწოდებლის გარანტია დღეებში')->integer()->minValue(0),
                    $read('last_synced_at', 'ბოლო განახლება'),
                ])->columns(2)->columnSpanFull(),
            Section::make('SafeTech — პროდუქტის მართვა')
                ->schema([
                    Toggle::make('is_active')->label('პროდუქტი აქტიურია'),
                    Textarea::make('description')->label('ხელით შევსებული აღწერა')->rows(6)->columnSpanFull(),
                    $image('image', 'supplier-products')->label('მთავარი ფოტო'),
                    $image('gallery', 'supplier-products/gallery')->label('ფოტოგალერეა')
                        ->multiple()->reorderable()->maxFiles(8),
                ])->columns(2)->columnSpanFull(),
        ]);
    }
}
