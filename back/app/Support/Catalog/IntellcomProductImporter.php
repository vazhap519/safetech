<?php

namespace App\Support\Catalog;

use App\Models\Supplier;
use App\Models\SupplierProduct;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class IntellcomProductImporter
{
    public function __construct(private IntellcomCatalog $catalog) {}

    // Supplier prices and stock are DECIMAL(14, 2). Never round a lower
    // bound up to a full pack or silently change a quoted price.
    private static function fitsStorage(?string $value): bool
    {
        return $value === null || preg_match('/^0*[0-9]{1,12}(?:\.[0-9]{1,2}0*)?$/D', $value) === 1;
    }

    public function import(bool $dryRun = true): array
    {
        $snapshot = $this->catalog->snapshot();
        $stamp = (int) ($snapshot['generated_at'] ?? 0);
        if ($stamp < now()->timestamp - 3600 || $stamp > now()->timestamp + 300) {
            throw new RuntimeException('Missing or stale snapshot');
        }

        $products = $snapshot['products'] ?? [];
        if (! is_array($products) || $products === []) {
            throw new RuntimeException('Empty catalogue');
        }

        $supplier = Supplier::query()->where('name', 'Intellcom Group')->sole();
        if (! $supplier->is_active) {
            throw new RuntimeException('Supplier is disabled');
        }

        $conflicts = 0;
        $rows = [];
        $syncedAt = now()->setTimestamp($stamp);
        foreach ($products as $item) {
            $code = (string) $item['code'];
            $qty = (string) $item['qty'];
            if (! preg_match('/^[0-9]{5}$/D', $code) || isset($rows[$code])
                || strlen($qty) > 64 || ! preg_match('/^\d+(?:\.\d+)?\+?$/D', $qty)
                || ! self::fitsStorage(rtrim($qty, '+'))
                || ! self::fitsStorage($item['cost']) || ! self::fitsStorage($item['retail'])) {
                throw new RuntimeException('Invalid product data');
            }

            $conflict = IntellcomCatalog::stockConflict($item, $snapshot['locations'] ?? []);
            $conflicts += (int) $conflict;
            $rows[$code] = [
                'supplier_id' => $supplier->id,
                'external_code' => $code,
                'name' => $item['name'] ?: $item['model'],
                'brand' => $item['brand'] ?: null,
                'model' => $item['model'] ?: null,
                'purchase_price' => $item['cost'],
                'retail_price' => $item['retail'],
                'currency' => 'GEL',
                'stock_quantity' => rtrim($qty, '+'),
                'stock_label' => $qty,
                'stock_is_lower_bound' => str_ends_with($qty, '+'),
                'in_stock' => $conflict ? null : $item['available'],
                'by_order' => $item['by_order'],
                'warehouse_stock' => json_encode($item['stock'], JSON_THROW_ON_ERROR),
                'category_ids' => json_encode($item['categories'], JSON_THROW_ON_ERROR),
                'warranty_days' => $item['warranty_days'],
                'pack_quantity' => $item['pack'],
                'source_present' => true,
                'last_synced_at' => $syncedAt,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $summary = [
            'supplier_id' => $supplier->id,
            'products' => count($rows),
            'stock_conflicts' => $conflicts,
            'with_purchase_price' => collect($rows)->where('purchase_price', '>', 0)->count(),
            'with_retail_price' => collect($rows)->where('retail_price', '>', 0)->count(),
            'in_stock' => collect($rows)->where('in_stock', true)->where('by_order', false)->filter(fn (array $row): bool => IntellcomCatalog::hasFullPack(['qty' => $row['stock_label']], $row['pack_quantity']))->count(),
            'by_order' => collect($rows)->where('by_order', true)->count(),
            'dry_run' => $dryRun,
        ];
        if ($dryRun) {
            return $summary;
        }

        return DB::transaction(function () use ($supplier, $rows, $summary, $syncedAt): array {
            $locked = Supplier::query()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if (! $locked->is_active || $locked->name !== 'Intellcom Group') {
                throw new RuntimeException('Supplier changed or disabled');
            }
            $items = SupplierProduct::query()->where('supplier_id', $locked->id);
            $latest = $items->clone()->max('last_synced_at');
            if ($latest && $syncedAt->lt(now()->parse($latest))) {
                throw new RuntimeException('Older snapshot rejected');
            }

            // Manual images, descriptions, galleries and disabled flags stay untouched.
            $columns = [
                'name', 'brand', 'model', 'purchase_price', 'retail_price', 'currency', 'stock_quantity',
                'stock_label', 'stock_is_lower_bound', 'in_stock', 'by_order', 'warehouse_stock', 'category_ids',
                'warranty_days', 'pack_quantity', 'source_present', 'last_synced_at', 'updated_at',
            ];
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('supplier_products')->upsert($chunk, ['supplier_id', 'external_code'], $columns);
            }
            $missing = $items->clone()->where('source_present', true)
                ->whereNotIn('external_code', array_column($rows, 'external_code'))
                ->update(['source_present' => false, 'in_stock' => null, 'updated_at' => now()]);

            return $summary + [
                'currency' => 'GEL', 'processed' => count($rows), 'missing_from_source' => $missing,
                'total_saved' => $items->count(),
            ];
        }, 3);
    }
}
