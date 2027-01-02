<?php

namespace App\Filament\Resources\SupplierProducts\Tables;

use App\Filament\Resources\SupplierProducts\SupplierProductResource;
use App\Models\SupplierProduct;
use App\Support\Catalog\IntellcomProductDetails;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class SupplierProductsTable
{
    public static function configure(Table $table): Table
    {
        $bulk = fn (bool $active) => BulkAction::make($active ? 'activate' : 'deactivate')
            ->label($active ? 'მონიშნულის ჩართვა' : 'მონიშნულის გამორთვა')
            ->color($active ? 'success' : 'danger')->requiresConfirmation()
            ->action(function (Collection $records) use ($active): void {
                foreach ($records as $record) {
                    if (SupplierProductResource::canEdit($record)) {
                        $record->update(['is_active' => $active]);
                    }
                }
            })->deselectRecordsAfterCompletion();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->columns([
                ImageColumn::make('image')->label('ხელით ატვირთული ფოტო')->disk('public')->size(55)->toggleable(),
                TextColumn::make('external_code')->label('კოდი')->searchable()->sortable(),
                TextColumn::make('name')->label('პროდუქტი')->searchable()->wrap()->limit(85)
                    ->description(fn (SupplierProduct $record) => trim($record->brand.' '.$record->model)),
                app(IntellcomProductDetails::class)->column(),
                TextColumn::make('purchase_price')->state(fn (SupplierProduct $record) => $record->hasCurrentSource() ? $record->purchase_price : null)->label('სადილერო · შიდა')
                    ->money(fn (SupplierProduct $record) => $record->currency)->placeholder('უცნობია')->sortable(),
                TextColumn::make('retail_price')->state(fn (SupplierProduct $record) => $record->hasCurrentSource() ? $record->retail_price : null)->label('მომწოდებლის საცალო')
                    ->money(fn (SupplierProduct $record) => $record->currency)->placeholder('მოთხოვნით')->sortable(),
                TextColumn::make('stock_label')->label('მარაგი')->badge()
                    ->state(function (SupplierProduct $record): string {
                        if (! $record->source_present || ! $record->is_active || ! $record->supplier?->is_active) {
                            return 'არააქტიური';
                        }
                        if (! $record->hasCurrentSource()) {
                            return 'გადასამოწმებელია';
                        }
                        if ($record->by_order) {
                            return 'შეკვეთით';
                        }
                        if ($record->in_stock === null || $record->stock_quantity === null) {
                            return 'უცნობია';
                        }

                        if ($record->in_stock && $record->stock_quantity > 0 && ($record->pack_quantity < 1 || $record->stock_quantity < $record->pack_quantity)) {
                            return ($record->stock_label ?: $record->stock_quantity).' · შეფუთება გადასამოწმებელია';
                        }

                        return $record->in_stock && $record->stock_quantity > 0
                            ? ($record->stock_label ?: $record->stock_quantity) : 'არ არის';
                    }),
                TextColumn::make('supplier.name')->label('მომწოდებელი')->badge()->sortable(),
                TextColumn::make('brand')->label('ბრენდი')->searchable()->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('model')->label('მოდელი')->searchable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('by_order')->label('შეკვეთით')->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('source_present')->label('წყაროშია')->boolean()->toggleable(),
                ToggleColumn::make('is_active')->label('აქტიური')
                    ->disabled(fn (SupplierProduct $record): bool => ! SupplierProductResource::canEdit($record)),
                TextColumn::make('last_synced_at')->label('განახლება')->dateTime('d.m.Y H:i')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label('მომწოდებელი')->relationship('supplier', 'name'),
                SelectFilter::make('brand')->label('ბრენდი')->searchable()
                    ->options(fn (): array => SupplierProduct::whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand', 'brand')->all()),
                Filter::make('available')->label('მხოლოდ დადასტურებული მარაგი')->query(fn (Builder $query) => $query->available()),
                Filter::make('no_retail')->label('საცალო ფასის გარეშე')
                    ->query(fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('retail_price')->orWhere('retail_price', '<=', 0))),
                TernaryFilter::make('is_active')->label('აქტიურობა'),
                TernaryFilter::make('in_stock')->label('მომწოდებლის მარაგის ნიშანი'),
                TernaryFilter::make('by_order')->label('წინასწარი შეკვეთით'),
                TernaryFilter::make('source_present')->label('წყაროშია'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([$bulk(true), $bulk(false)])])
            ->defaultSort('name')->paginationPageOptions([25, 50, 100])->defaultPaginationPageOption(25);
    }
}
