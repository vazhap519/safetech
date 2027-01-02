<?php

namespace App\Support\Catalog;

use App\Filament\Pages\IntellcomCatalogPage;
use DateTimeInterface;
use Filament\Tables\Columns\ViewColumn;
use Illuminate\Database\Eloquent\Model;

final class IntellcomProductDetails
{
    private ?array $snapshot = null;

    public function __construct(private IntellcomCatalog $catalog) {}

    public function column(): ViewColumn
    {
        return ViewColumn::make('intellcom_details')
            ->label('აღწერა და მახასიათებლები')
            ->visible(fn (): bool => IntellcomCatalogPage::canAccess())
            ->state(fn (Model $record): array => $this->details($record))
            ->view('filament.pages.intellcom-details');
    }

    public function details(Model $record): array
    {
        if (! IntellcomCatalogPage::canAccess() || $record->supplier?->name !== 'Intellcom Group'
            || ! $record->source_present || ! preg_match('/^[0-9]{5}$/D', (string) $record->external_code)) {
            return [];
        }

        // One instance per table. Never put temporary URLs or partner fields in column state.
        $this->snapshot ??= $this->catalog->snapshot() ?? [];
        $stamp = (int) ($this->snapshot['generated_at'] ?? 0);
        $item = $this->snapshot['products'][$record->external_code] ?? null;
        $synced = $record->last_synced_at;
        if (! $synced instanceof DateTimeInterface || $synced->getTimestamp() !== $stamp
            || $stamp < now()->timestamp - 3600 || $stamp > now()->timestamp + 300
            || ! is_array($item) || ($item['code'] ?? null) !== (string) $record->external_code) {
            return [];
        }

        return [
            'thumbnail' => filled($record->image) ? null : $this->catalog->thumbnail($item),
            'description' => filled($record->description) ? $record->description : ($item['description'] ?? ''),
            'features' => $item['features'] ?? [],
        ];
    }
}
