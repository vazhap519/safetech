<?php

namespace App\Support\Catalog;

use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

final class CatalogPriceImporter
{
    private const SNAPSHOT_FIELDS = [
        'supplier_id', 'supplier', 'brand', 'model', 'sku', 'purchase_price',
        'currency', 'exchange_rate', 'markup_percentage', 'sale_price', 'stock_quantity',
    ];

    private const HEADERS = [
        'component_key', 'service_slug', 'supplier', 'brand', 'model', 'sku',
        'purchase_price', 'currency', 'exchange_rate', 'markup_percentage',
        'sale_price', 'stock_quantity',
    ];

    /** @return array{rows: array<int, array<string, mixed>>, valid: int, invalid: int} */
    public function preview(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        if (! in_array($extension, ['csv', 'txt', 'xlsx', 'xlsm'], true)) {
            throw new RuntimeException('დაშვებულია მხოლოდ CSV, TXT, XLSX ან XLSM ფაილი.');
        }
        $rawRows = in_array($extension, ['xlsx', 'xlsm'], true)
            ? $this->readXlsx($path)
            : $this->readCsv($path);

        if ($rawRows === []) {
            throw new RuntimeException('ფაილი ცარიელია.');
        }
        if (count($rawRows) > 501) {
            throw new RuntimeException('ერთ იმპორტში მაქსიმუმ 500 მონაცემის სტრიქონია დაშვებული.');
        }

        $headers = array_map($this->normalizeHeader(...), array_shift($rawRows));
        $rows = [];
        foreach ($rawRows as $offset => $values) {
            if (collect($values)->every(fn ($value): bool => trim((string) $value) === '')) {
                continue;
            }
            $data = [];
            foreach ($headers as $index => $header) {
                if ($header !== '') {
                    $data[$header] = trim((string) ($values[$index] ?? ''));
                }
            }
            $rows[] = $this->validateRow($data, $offset + 2);
        }

        return [
            'rows' => $rows,
            'valid' => count(array_filter($rows, fn (array $row): bool => $row['errors'] === [])),
            'invalid' => count(array_filter($rows, fn (array $row): bool => $row['errors'] !== [])),
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    public function import(array $rows): int
    {
        return $this->importWithHistory($rows)->row_count;
    }

    /** @param array<int, array<string, mixed>> $rows */
    public function importWithHistory(array $rows, ?string $fileName = null): CatalogPriceImport
    {
        $validatedRows = collect($rows)->map(fn (array $row): array => $this->validateRow(
            (array) ($row['data'] ?? []),
            (int) ($row['line'] ?? 0),
        ))->all();

        if (collect($validatedRows)->contains(fn (array $row): bool => $row['errors'] !== [])) {
            throw new RuntimeException('იმპორტამდე ყველა შეცდომა უნდა გამოსწორდეს.');
        }

        return DB::transaction(function () use ($validatedRows, $fileName): CatalogPriceImport {
            $count = 0;
            $snapshot = [];
            foreach ($validatedRows as $row) {
                $data = $row['data'];
                $item = QuoteCatalogItem::query()->findOrFail($row['item_id']);
                $before = $item->only(self::SNAPSHOT_FIELDS);
                $supplierName = $data['supplier'] ?: null;
                $supplier = null;
                if ($supplierName) {
                    $supplier = Supplier::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($supplierName)])->first()
                        ?? Supplier::query()->create(['name' => $supplierName]);
                }
                $item->update([
                    'supplier_id' => $supplier?->getKey(),
                    'supplier' => $supplier?->name,
                    'brand' => $data['brand'] ?: $item->brand,
                    'model' => $data['model'] ?: $item->model,
                    'sku' => $data['sku'] ?: $item->sku,
                    'purchase_price' => $this->nullableFloat($data['purchase_price']),
                    'currency' => $data['currency'],
                    'exchange_rate' => (float) $data['exchange_rate'],
                    'markup_percentage' => (float) $data['markup_percentage'],
                    'sale_price' => $this->nullableFloat($data['sale_price']),
                    'stock_quantity' => $this->nullableFloat($data['stock_quantity']),
                ]);
                $snapshot[] = [
                    'item_id' => $item->getKey(),
                    'name' => $item->name,
                    'before' => $before,
                    'after' => $item->fresh()->only(self::SNAPSHOT_FIELDS),
                ];
                $count++;
            }

            return CatalogPriceImport::query()->create([
                'imported_by' => auth()->id(),
                'file_name' => $fileName ? mb_substr($fileName, 0, 255) : null,
                'row_count' => $count,
                'snapshot' => $snapshot,
            ]);
        });
    }

    public function rollback(CatalogPriceImport $import): int
    {
        if ($import->rolled_back_at !== null) {
            throw new RuntimeException('ეს იმპორტი უკვე გაუქმებულია.');
        }
        if (CatalogPriceImport::query()->whereNull('rolled_back_at')->where('id', '>', $import->getKey())->exists()) {
            throw new RuntimeException('ჯერ უფრო ახალი იმპორტი უნდა გაუქმდეს.');
        }

        return DB::transaction(function () use ($import): int {
            $snapshot = (array) $import->snapshot;
            foreach ($snapshot as $entry) {
                $item = QuoteCatalogItem::query()->lockForUpdate()->findOrFail($entry['item_id']);
                if (! $this->snapshotMatches($item, (array) $entry['after'])) {
                    throw new RuntimeException("„{$item->name}“ იმპორტის შემდეგ ხელით შეიცვალა; rollback უსაფრთხოების მიზნით შეჩერდა.");
                }
            }

            foreach ($snapshot as $entry) {
                QuoteCatalogItem::query()->findOrFail($entry['item_id'])->update((array) $entry['before']);
            }
            $import->update(['rolled_back_at' => now(), 'rolled_back_by' => auth()->id()]);

            return count($snapshot);
        });
    }

    /** @param array<string, mixed> $expected */
    private function snapshotMatches(QuoteCatalogItem $item, array $expected): bool
    {
        foreach (self::SNAPSHOT_FIELDS as $field) {
            if ((string) ($item->{$field} ?? '') !== (string) ($expected[$field] ?? '')) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, string> $data @return array<string, mixed> */
    private function validateRow(array $data, int $line): array
    {
        $data = array_merge(array_fill_keys(self::HEADERS, ''), $data);
        $data['currency'] = strtoupper($data['currency'] ?: 'GEL');
        $data['exchange_rate'] = $data['exchange_rate'] ?: '1';
        $data['markup_percentage'] = $data['markup_percentage'] ?: '60';
        $errors = [];

        if ($data['component_key'] === '') {
            $errors[] = 'component_key აუცილებელია';
        }
        if (! in_array($data['currency'], ['GEL', 'USD', 'EUR', 'GBP', 'TRY', 'CNY'], true)) {
            $errors[] = 'ვალუტა არ არის მხარდაჭერილი';
        }
        if (! is_numeric($data['exchange_rate']) || (float) $data['exchange_rate'] <= 0) {
            $errors[] = 'exchange_rate უნდა იყოს ნულზე მეტი რიცხვი';
        }
        foreach (['markup_percentage'] as $field) {
            if (! is_numeric($data[$field]) || (float) $data[$field] < 0) {
                $errors[] = "{$field} უნდა იყოს დადებითი რიცხვი";
            }
        }
        foreach (['purchase_price', 'sale_price', 'stock_quantity'] as $field) {
            if ($data[$field] !== '' && (! is_numeric($data[$field]) || (float) $data[$field] < 0)) {
                $errors[] = "{$field} არასწორია";
            }
        }

        $query = QuoteCatalogItem::query()->where('component_key', $data['component_key']);
        if ($data['service_slug'] !== '') {
            $query->whereHas('service', fn ($service) => $service->where('slug', $data['service_slug']));
        }
        $matches = $query->limit(2)->get();
        if ($matches->isEmpty()) {
            $errors[] = 'კომპონენტი ვერ მოიძებნა';
        } elseif ($matches->count() > 1) {
            $errors[] = 'component_key რამდენიმე სერვისშია — მიუთითეთ service_slug';
        }

        return [
            'line' => $line,
            'item_id' => $matches->count() === 1 ? $matches->first()->getKey() : null,
            'name' => $matches->count() === 1 ? $matches->first()->name : $data['component_key'],
            'data' => $data,
            'errors' => $errors,
        ];
    }

    /** @return array<int, array<int, string>> */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if (! $handle) {
            throw new RuntimeException('ფაილი ვერ გაიხსნა.');
        }
        $sample = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
        $rows = [];
        while (($row = fgetcsv($handle, separator: $delimiter)) !== false) {
            $rows[] = array_map(fn ($value): string => trim((string) $value), $row);
        }
        fclose($handle);

        return $rows;
    }

    /** @return array<int, array<int, string>> */
    private function readXlsx(string $path): array
    {
        if (! class_exists(XlsxReader::class) || ! class_exists(\ZipArchive::class)) {
            throw new RuntimeException('Excel იმპორტისთვის სერვერზე PHP Zip extension აუცილებელია.');
        }
        $reader = new XlsxReader;
        $opened = false;
        $rows = [];
        try {
            $reader->open($path);
            $opened = true;
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(
                        fn ($value): string => is_scalar($value) || $value === null ? (string) $value : '',
                        $row->toArray(),
                    );
                    if (count($rows) > 501) {
                        break 2;
                    }
                }

                break;
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('Excel ფაილი ვერ გაიხსნა: '.$exception->getMessage(), previous: $exception);
        } finally {
            if ($opened) {
                $reader->close();
            }
        }

        return $rows;
    }

    private function normalizeHeader(string $header): string
    {
        $header = strtolower(trim(preg_replace('/[\s\/\-]+/', '_', $header) ?? ''));

        return match ($header) {
            'model_sku', 'model_or_sku' => 'sku',
            'margin', 'margin_percentage', 'markup' => 'markup_percentage',
            'cost', 'cost_price' => 'purchase_price',
            'price', 'selling_price' => 'sale_price',
            'stock', 'quantity' => 'stock_quantity',
            default => in_array($header, self::HEADERS, true) ? $header : '',
        };
    }

    private function nullableFloat(string $value): ?float
    {
        return $value === '' ? null : (float) $value;
    }
}
