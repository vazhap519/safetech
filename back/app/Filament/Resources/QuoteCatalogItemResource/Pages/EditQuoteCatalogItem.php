<?php

namespace App\Filament\Resources\QuoteCatalogItemResource\Pages;

use App\Filament\Resources\QuoteCatalogItemResource;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditQuoteCatalogItem extends EditRecord
{
    protected static string $resource = QuoteCatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('selectSupplierOffer')
                ->label('მომწოდებლის ფასის არჩევა')
                ->icon('heroicon-o-arrows-right-left')
                ->schema([
                    Select::make('offer_id')->label('შეთავაზება')
                        ->options(fn (): array => $this->record->supplierOffers()->available()
                            ->with('supplier')->get()->sortBy(fn (SupplierOffer $offer): float => $offer->costInGel())
                            ->mapWithKeys(fn (SupplierOffer $offer): array => [
                                $offer->getKey() => sprintf(
                                    '%s · %s %s = %.2f GEL · მარაგი: %s · %s დღე',
                                    $offer->supplier?->name ?? '—',
                                    $offer->purchase_price,
                                    $offer->currency,
                                    $offer->costInGel(),
                                    $offer->stock_quantity ?? 'უცნობია',
                                    $offer->lead_time_days ?? '—',
                                ),
                            ])->all())
                        ->required()->searchable(),
                ])
                ->action(function (array $data): void {
                    $offer = $this->record->supplierOffers()->findOrFail($data['offer_id']);
                    $offer->promoteToCatalog();
                    $this->record->refresh();
                    $this->refreshFormData(['supplier_id', 'purchase_price', 'currency', 'exchange_rate', 'stock_quantity']);
                    Notification::make()->title('მომწოდებლის შეთავაზება არჩეულია და ფასი გადაითვალა')->success()->send();
                }),
            Action::make('selectBestSupplierOffer')
                ->label('საუკეთესო ფასის არჩევა')
                ->icon('heroicon-o-sparkles')
                ->requiresConfirmation()
                ->action(function (): void {
                    $offer = $this->record->bestAvailableSupplierOffer();
                    if (! $offer) {
                        Notification::make()->title('ხელმისაწვდომი შეთავაზება ვერ მოიძებნა')->warning()->send();

                        return;
                    }
                    $offer->promoteToCatalog();
                    $this->record->refresh();
                    $this->refreshFormData(['supplier_id', 'purchase_price', 'currency', 'exchange_rate', 'stock_quantity']);
                    Notification::make()->title('საუკეთესო ხელმისაწვდომი ფასი არჩეულია')->success()->send();
                }),
            Action::make('restoreHistoricalPrice')
                ->label('ძველი ფასის აღდგენა')
                ->icon('heroicon-o-clock')
                ->schema([
                    Select::make('history_id')->label('ფასის თარიღი')->options(fn (): array => $this->record
                        ->priceHistory()->limit(100)->get()->mapWithKeys(fn ($row): array => [
                            $row->getKey() => ($row->effective_at?->format('Y-m-d H:i') ?? '—').' · '.($row->sale_price ?: 'ავტომატური').' GEL',
                        ])->all())->required()->searchable(),
                ])
                ->requiresConfirmation()
                ->action(function (array $data): void {
                    $history = $this->record->priceHistory()->findOrFail($data['history_id']);
                    $supplierId = $history->supplier_id;
                    if (! $supplierId && $history->supplier) {
                        $supplierId = Supplier::query()->firstOrCreate(['name' => $history->supplier])->getKey();
                    }
                    $this->record->update([
                        'supplier_id' => $supplierId,
                        'supplier' => $history->supplier,
                        'purchase_price' => $history->purchase_price,
                        'currency' => $history->currency ?: 'GEL',
                        'exchange_rate' => $history->exchange_rate ?: 1,
                        'markup_percentage' => $history->markup_percentage,
                        'sale_price' => $history->sale_price,
                        'stock_quantity' => $history->stock_quantity,
                    ]);
                    $this->refreshFormData(['supplier_id', 'purchase_price', 'currency', 'exchange_rate', 'markup_percentage', 'sale_price', 'stock_quantity']);
                    Notification::make()->title('ისტორიული ფასი აღდგენილია')->success()->send();
                }),
            DeleteAction::make()->requiresConfirmation(),
        ];
    }
}
