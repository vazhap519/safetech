<?php

namespace App\Filament\Resources\QuoteCatalogItemResource\Pages;

use App\Filament\Resources\QuoteCatalogItemResource;
use App\Models\Supplier;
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
