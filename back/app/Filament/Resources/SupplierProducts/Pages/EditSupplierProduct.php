<?php

namespace App\Filament\Resources\SupplierProducts\Pages;

use App\Filament\Resources\SupplierProducts\SupplierProductResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

class EditSupplierProduct extends EditRecord
{
    protected static string $resource = SupplierProductResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! $this->getRecord()->hasCurrentSource()) {
            foreach (['purchase_price', 'retail_price', 'stock_label'] as $field) {
                $data[$field] = null;
            }
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return Arr::only($data, ['is_active', 'description', 'image', 'gallery']);
    }
}
