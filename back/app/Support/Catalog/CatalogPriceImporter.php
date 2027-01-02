<?php

namespace App\Support\Catalog;

use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Models\ServicePackage;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;
use Throwable;

final class CatalogPriceImporter
{
    private const SNAPSHOT_FIELDS = [
        'supplier_id', 'supplier', 'supplier_url', 'brand', 'model', 'sku', 'purchase_price',
        'currency', 'exchange_rate', 'markup_percentage', 'sale_price', 'stock_quantity',
    ];

    private const HEADERS = [
        'component_key', 'service_slug', 'supplier', 'brand', 'model', 'sku',
        'purchase_price', 'currency', 'exchange_rate', 'markup_percentage',
        'sale_price', 'stock_quantity', 'offer_only', 'select_best',
        'minimum_order_quantity', 'lead_time_days', 'valid_until', 'catalog_only',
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
        foreach (array_count_values($headers) as $header => $count) {
            if ($header !== '' && $count > 1) {
                throw new RuntimeException("სვეტი {$header} მეორდება. დატოვეთ მხოლოდ ერთი სვეტი.");
            }
        }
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
            $rows[] = $this->validateRow($data, $offset + 2, preview: true);
        }

        $this->flagDuplicateOffers($rows);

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
            isset($row['columns'])
                ? array_intersect_key((array) ($row['data'] ?? []), array_flip($row['columns']))
                : (array) ($row['data'] ?? []),
            (int) ($row['line'] ?? 0),
        ) + ['revision' => $row['revision'] ?? null])->all();

        $this->flagDuplicateOffers($validatedRows);
        if (collect($validatedRows)->contains(fn (array $row): bool => $row['errors'] !== [])) {
            throw new RuntimeException('იმპორტამდე ყველა შეცდომა უნდა გამოსწორდეს.');
        }

        return DB::transaction(function () use ($validatedRows, $fileName): CatalogPriceImport {
            $count = 0;
            $snapshot = [];
            $touchedItems = [];
            $revisions = [];
            $selectBest = [];
            foreach ($validatedRows as $row) {
                $data = $row['data'];
                // Defaults validate blank cells. Absent columns must not erase saved values.
                $fields = array_fill_keys($row['columns'], true);
                if (isset($fields['supplier'])) {
                    $fields['supplier_id'] = $fields['supplier_url'] = true;
                }
                $item = QuoteCatalogItem::query()->lockForUpdate()->findOrFail($row['item_id']);
                $itemId = (int) $item->getKey();
                if (! isset($touchedItems[$itemId])) {
                    $offers = $this->offerSnapshot($item);
                    $revisions[$itemId] = $this->revision($item, $offers);
                    $touchedItems[$itemId] = [
                        'item' => $item,
                        'before' => $item->only(self::SNAPSHOT_FIELDS),
                        'offers_before' => $offers,
                    ];
                }
                if ($row['revision'] !== $revisions[$itemId]) {
                    throw new RuntimeException('კატალოგი ან შეთავაზება შეიცვალა. ხელახლა შეამოწმეთ ფაილი.');
                }
                $supplierName = $data['supplier'] ?: null;
                $supplier = null;
                if ($supplierName) {
                    $supplier = Supplier::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($supplierName)])->first()
                        ?? Supplier::query()->create(['name' => $supplierName]);
                }
                if (! $this->booleanValue($data['catalog_only']) && $supplier && $data['purchase_price'] !== '') {
                    SupplierOffer::query()->updateOrCreate([
                        'quote_catalog_item_id' => $itemId,
                        'supplier_id' => $supplier->getKey(),
                    ], array_intersect_key([
                        'purchase_price' => (float) $data['purchase_price'],
                        'currency' => $data['currency'],
                        'exchange_rate' => (float) $data['exchange_rate'],
                        'stock_quantity' => $this->nullableFloat($data['stock_quantity']),
                        'minimum_order_quantity' => (float) $data['minimum_order_quantity'],
                        'lead_time_days' => $data['lead_time_days'] === '' ? null : (int) $data['lead_time_days'],
                        'valid_until' => $data['valid_until'] ?: null,
                    ], $fields));
                }
                if (! $this->booleanValue($data['offer_only'])) {
                    // Prior rows in this same file may have switched the supplier.
                    if ($supplier && $item->supplier_id !== $supplier->getKey()
                        && $this->missingSupplierFields($item, $row['columns'])) {
                        throw new RuntimeException('მომწოდებლის შეცვლისთვის მონაცემები არასრულია.');
                    }
                    $item->update(array_intersect_key([
                        'supplier_id' => $supplier?->getKey(),
                        'supplier' => $supplier?->name,
                        'supplier_url' => $item->supplier_id === $supplier?->getKey() ? $item->supplier_url : null,
                        'brand' => $data['brand'] ?: $item->brand,
                        'model' => $data['model'] ?: $item->model,
                        'sku' => $data['sku'] ?: $item->sku,
                        'purchase_price' => $this->nullableFloat($data['purchase_price']),
                        'currency' => $data['currency'],
                        'exchange_rate' => (float) $data['exchange_rate'],
                        'markup_percentage' => (float) $data['markup_percentage'],
                        'sale_price' => $this->nullableFloat($data['sale_price']),
                        'stock_quantity' => $this->nullableFloat($data['stock_quantity']),
                    ], $fields));
                }
                $selectBest[$itemId] = ($selectBest[$itemId] ?? false) || $this->booleanValue($data['select_best']);
                $count++;
            }

            foreach ($touchedItems as $itemId => $entry) {
                /** @var QuoteCatalogItem $item */
                $item = $entry['item'];
                if ($selectBest[$itemId] ?? false) {
                    $item->bestAvailableSupplierOffer()?->promoteToCatalog();
                }
                $item->refresh();
                $snapshot[] = [
                    'item_id' => $itemId,
                    'name' => $item->name,
                    'before' => $entry['before'],
                    'after' => $item->only(self::SNAPSHOT_FIELDS),
                    'offers_before' => $entry['offers_before'],
                    'offers_after' => $this->offerSnapshot($item),
                ];
            }

            $batch = CatalogPriceImport::query()->create([
                'imported_by' => auth()->id(),
                'file_name' => $fileName ? mb_substr($fileName, 0, 255) : null,
                'row_count' => $count,
                'snapshot' => $snapshot,
            ]);

            ServicePackage::refreshPublicContent();

            return $batch;
        });
    }

    public function rollback(CatalogPriceImport $import): int
    {
        if ($blocker = $this->rollbackBlocker($import)) {
            throw new RuntimeException($blocker);
        }

        return DB::transaction(function () use ($import): int {
            $import = CatalogPriceImport::query()->lockForUpdate()->findOrFail($import->getKey());
            if ($import->rolled_back_at !== null || CatalogPriceImport::whereNull('rolled_back_at')->where('id', '>', $import->getKey())->exists()) {
                throw new RuntimeException('იმპორტის მდგომარეობა შეიცვალა. განაახლეთ სია.');
            }
            $snapshot = (array) $import->snapshot;
            foreach ($snapshot as $entry) {
                $item = QuoteCatalogItem::query()->lockForUpdate()->findOrFail($entry['item_id']);
                if (! $this->snapshotMatches($item, (array) $entry['after'])) {
                    throw new RuntimeException("„{$item->name}“ იმპორტის შემდეგ ხელით შეიცვალა; rollback უსაფრთხოების მიზნით შეჩერდა.");
                }
                if (array_key_exists('offers_after', $entry) && $this->offerSnapshot($item) !== (array) $entry['offers_after']) {
                    throw new RuntimeException("„{$item->name}“ მომწოდებლის შეთავაზებები იმპორტის შემდეგ შეიცვალა; rollback შეჩერდა.");
                }
            }

            foreach ($snapshot as $entry) {
                $item = QuoteCatalogItem::query()->findOrFail($entry['item_id']);
                if (array_key_exists('offers_before', $entry)) {
                    $before = (array) $entry['offers_before'];
                    $added = array_diff(array_column($entry['offers_after'] ?? [], 'supplier_id'), array_column($before, 'supplier_id'));
                    $item->supplierOffers()->whereIn('supplier_id', $added)->delete();
                    foreach ($before as $offer) {
                        $item->supplierOffers()->updateOrCreate(['supplier_id' => $offer['supplier_id']], $offer);
                    }
                }
                $item->update((array) $entry['before']);
            }
            $import->update(['rolled_back_at' => now(), 'rolled_back_by' => auth()->id()]);

            ServicePackage::refreshPublicContent();

            return count($snapshot);
        });
    }

    public function rollbackBlocker(CatalogPriceImport $import): ?string
    {
        if ($import->rolled_back_at !== null) {
            return 'ეს იმპორტი უკვე გაუქმებულია.';
        }
        if (CatalogPriceImport::query()->whereNull('rolled_back_at')->where('id', '>', $import->getKey())->exists()) {
            return 'ჯერ უფრო ახალი აქტიური იმპორტი უნდა გაუქმდეს.';
        }

        foreach ((array) $import->snapshot as $entry) {
            $item = QuoteCatalogItem::query()->find($entry['item_id'] ?? null);
            if (! $item) {
                return 'იმპორტში არსებული კატალოგის პოზიცია აღარ არსებობს.';
            }
            if (! $this->snapshotMatches($item, (array) ($entry['after'] ?? []))) {
                return "„{$item->name}“ იმპორტის შემდეგ ხელით შეიცვალა.";
            }
            if (array_key_exists('offers_after', $entry) && $this->offerSnapshot($item) !== (array) $entry['offers_after']) {
                return "„{$item->name}“ მომწოდებლის შეთავაზებები იმპორტის შემდეგ შეიცვალა.";
            }
        }

        return null;
    }

    /** @return array{items:int, offers:int} */
    public function rollbackSummary(CatalogPriceImport $import): array
    {
        $snapshot = (array) $import->snapshot;

        return [
            'items' => count($snapshot),
            'offers' => collect($snapshot)->sum(fn (array $entry): int => count((array) ($entry['offers_after'] ?? []))),
        ];
    }

    /** @return array{price_increased:int, price_decreased:int, stock_increased:int, stock_decreased:int} */
    public function changeSummary(CatalogPriceImport $import): array
    {
        $summary = [
            'price_increased' => 0,
            'price_decreased' => 0,
            'stock_increased' => 0,
            'stock_decreased' => 0,
        ];

        foreach ((array) $import->snapshot as $entry) {
            $before = (array) ($entry['before'] ?? []);
            $after = (array) ($entry['after'] ?? []);
            $beforePrice = $this->effectiveSnapshotPrice($before);
            $afterPrice = $this->effectiveSnapshotPrice($after);

            if ($beforePrice !== null && $afterPrice !== null) {
                if ($afterPrice > $beforePrice) {
                    $summary['price_increased']++;
                } elseif ($afterPrice < $beforePrice) {
                    $summary['price_decreased']++;
                }
            }

            $beforeStock = $this->nullableSnapshotFloat($before['stock_quantity'] ?? null);
            $afterStock = $this->nullableSnapshotFloat($after['stock_quantity'] ?? null);
            if ($beforeStock !== null && $afterStock !== null) {
                if ($afterStock > $beforeStock) {
                    $summary['stock_increased']++;
                } elseif ($afterStock < $beforeStock) {
                    $summary['stock_decreased']++;
                }
            }
        }

        return $summary;
    }

    /** @param array<string, mixed> $snapshot */
    private function effectiveSnapshotPrice(array $snapshot): ?float
    {
        $price = (new QuoteCatalogItem($snapshot))->effectiveSalePrice();

        return $price > 0 ? $price : null;
    }

    private function nullableSnapshotFloat(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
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

    // Check decimal places before float conversion, including scientific notation from XLSX.
    private function fitsDecimal(string $value, int $precision, int $scale): bool
    {
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0 || (float) $value >= 10 ** ($precision - $scale)) {
            return false;
        }

        [$mantissa, $exponent] = array_pad(explode('e', strtolower($value)), 2, '0');
        $fraction = explode('.', $mantissa, 2)[1] ?? '';
        $digits = str_replace('.', '', ltrim($mantissa, '+-'));
        $trailingZeros = strlen($digits) - strlen(rtrim($digits, '0'));

        return $trailingZeros === strlen($digits) || (int) $exponent >= strlen($fraction) - $trailingZeros - $scale;
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function flagDuplicateOffers(array &$rows): void
    {
        $groups = [];
        foreach ($rows as $index => $row) {
            $data = $row['data'];
            if ($row['item_id'] === null || $data['supplier'] === '' || $data['purchase_price'] === ''
                || $this->booleanValue($data['catalog_only'])) {
                continue;
            }
            // SupplierOffer has one record per catalog item and supplier.
            $groups[$row['item_id'].'|'.mb_strtolower($data['supplier'])][$index] = $row['line'];
        }
        foreach ($groups as $lines) {
            if (count($lines) < 2) {
                continue;
            }
            $message = 'ერთი მომწოდებლის შეთავაზება მეორდება. სტრიქონები '.implode(', ', array_slice($lines, 0, 5))
                .(count($lines) > 5 ? '…' : '');
            foreach ($lines as $index => $line) {
                $rows[$index]['errors'][] = $message;
            }
        }
    }

    private function missingSupplierFields(QuoteCatalogItem $item, array $columns): array
    {
        $required = [];
        if ($item->purchase_price !== null) {
            $required[] = 'purchase_price';
        }
        if ($item->currency !== 'GEL' || (float) $item->exchange_rate !== 1.0) {
            $required[] = 'currency';
        }
        if ($item->stock_quantity !== null) {
            $required[] = 'stock_quantity';
        }

        return array_diff($required, $columns);
    }

    private function revision(QuoteCatalogItem $item, array $offers): string
    {
        $fields = [...self::SNAPSHOT_FIELDS, 'id', 'service_id', 'component_key', 'name', 'is_active'];

        return hash('sha256', json_encode([$item->only($fields), $offers], JSON_THROW_ON_ERROR));
    }

    /** @param array<string, string> $data @return array<string, mixed> */
    private function validateRow(array $data, int $line, bool $preview = false): array
    {
        $columns = array_keys($data);
        $data = array_merge(array_fill_keys(self::HEADERS, ''), $data);
        foreach (['currency' => 'GEL', 'markup_percentage' => '60',
            'offer_only' => '0', 'select_best' => '0', 'catalog_only' => '0', 'minimum_order_quantity' => '1'] as $key => $default) {
            if ($data[$key] === '') {
                $data[$key] = $default;
            }
        }
        $data['currency'] = strtoupper($data['currency']);
        $errors = [];
        $currencyProvided = in_array('currency', $columns, true);
        if (! $currencyProvided && in_array('exchange_rate', $columns, true)) {
            $errors[] = 'კურსის შესაცვლელად მიუთითეთ ვალუტის სვეტიც (currency)';
        }
        if ($data['currency'] === 'GEL') {
            if ($data['exchange_rate'] === '') {
                $data['exchange_rate'] = '1';
            }
            if ($currencyProvided && ! in_array('exchange_rate', $columns, true)) {
                // Changing to GEL must replace the previous currency's conversion factor.
                $columns[] = 'exchange_rate';
            }
            if ($currencyProvided && (float) $data['exchange_rate'] !== 1.0) {
                $errors[] = 'GEL-ის კურსი უნდა იყოს 1';
            }
        }

        if ($data['component_key'] === '') {
            $errors[] = 'component_key აუცილებელია';
        }
        if (! in_array($data['currency'], ['GEL', 'USD', 'EUR', 'GBP', 'TRY', 'CNY'], true)) {
            $errors[] = 'ვალუტა არ არის მხარდაჭერილი';
        }
        if (! $this->fitsDecimal($data['exchange_rate'], 12, 6) || (float) $data['exchange_rate'] <= 0) {
            $errors[] = 'exchange_rate უნდა იყოს ნულზე მეტი რიცხვი';
        }
        foreach (['markup_percentage'] as $field) {
            if (! $this->fitsDecimal($data[$field], 6, 2)) {
                $errors[] = "{$field} უნდა იყოს 0-დან 9999.99-მდე, მაქსიმუმ 2 ათწილადით";
            }
        }
        foreach (['purchase_price', 'sale_price', 'stock_quantity'] as $field) {
            if ($data[$field] !== '' && ! $this->fitsDecimal($data[$field], 12, 2)) {
                $errors[] = "{$field} არასწორია";
            }
        }
        foreach (['offer_only', 'select_best', 'catalog_only'] as $field) {
            if (! in_array(strtolower($data[$field]), ['0', '1', 'true', 'false', 'yes', 'no'], true)) {
                $errors[] = "{$field} უნდა იყოს 0/1, yes/no ან true/false";
            }
        }
        if ($this->booleanValue($data['catalog_only']) && ($this->booleanValue($data['offer_only']) || $this->booleanValue($data['select_best']))) {
            $errors[] = 'catalog_only რეჟიმში offer_only და select_best გამორთული უნდა იყოს';
        }
        if ($this->booleanValue($data['offer_only']) && ($data['supplier'] === '' || $data['purchase_price'] === '')) {
            $errors[] = 'offer_only სტრიქონს supplier და purchase_price სჭირდება';
        }
        if (! $this->fitsDecimal($data['minimum_order_quantity'], 12, 2) || (float) $data['minimum_order_quantity'] <= 0) {
            $errors[] = 'minimum_order_quantity უნდა იყოს ნულზე მეტი';
        }
        if ($data['lead_time_days'] !== '' && (! ctype_digit($data['lead_time_days']) || (int) $data['lead_time_days'] < 0)) {
            $errors[] = 'lead_time_days უნდა იყოს დადებითი მთელი რიცხვი';
        }
        if ($data['valid_until'] !== '' && (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $data['valid_until'], $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
            $errors[] = 'valid_until ფორმატი უნდა იყოს YYYY-MM-DD';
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

        if ($matches->count() === 1 && $data['supplier'] !== '' && ! $this->booleanValue($data['offer_only'])) {
            $item = $matches->first();
            $current = $item->supplierRelation?->name ?? $item->supplier;
            if (mb_strtolower((string) $current) !== mb_strtolower($data['supplier'])
                && ($missing = $this->missingSupplierFields($item, $columns))) {
                $errors[] = 'მომწოდებლის შეცვლისას მიუთითეთ '.implode(', ', $missing);
            }
        }

        return [
            ...($preview && $matches->count() === 1 ? [
                'revision' => $this->revision($matches->first(), $this->offerSnapshot($matches->first())),
            ] : []),
            'columns' => $columns,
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
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }
        $start = ftell($handle);
        $sample = (string) fgets($handle);
        fseek($handle, $start);
        $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
        $rows = [];
        while (count($rows) <= 501 && ($row = fgetcsv($handle, separator: $delimiter, escape: '')) !== false) {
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
                        fn ($value): string => $value instanceof \DateTimeInterface
                            ? $value->format('Y-m-d')
                            : (is_scalar($value) || $value === null ? (string) $value : ''),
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
            'offer', 'supplier_offer', 'offer_mode' => 'offer_only',
            'auto_select_best', 'use_best_offer' => 'select_best',
            'moq', 'minimum_order' => 'minimum_order_quantity',
            'lead_time', 'delivery_days' => 'lead_time_days',
            'price_valid_until', 'expires_at' => 'valid_until',
            default => in_array($header, self::HEADERS, true) ? $header : '',
        };
    }

    private function nullableFloat(string $value): ?float
    {
        return $value === '' ? null : (float) $value;
    }

    private function booleanValue(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes'], true);
    }

    /** @return array<int, array<string, mixed>> */
    private function offerSnapshot(QuoteCatalogItem $item): array
    {
        return $item->supplierOffers()->orderBy('supplier_id')->when(DB::transactionLevel() > 0, fn ($query) => $query->lockForUpdate())->get()->map(fn (SupplierOffer $offer): array => [
            'supplier_id' => $offer->supplier_id,
            ...($offer->product_url === null ? [] : ['product_url' => $offer->product_url]),
            'purchase_price' => (string) $offer->purchase_price,
            'currency' => $offer->currency,
            'exchange_rate' => (string) $offer->exchange_rate,
            'stock_quantity' => $offer->stock_quantity === null ? null : (string) $offer->stock_quantity,
            'minimum_order_quantity' => (string) $offer->minimum_order_quantity,
            'lead_time_days' => $offer->lead_time_days,
            'valid_until' => $offer->valid_until?->toDateString(),
            'is_preferred' => (bool) $offer->is_preferred,
            'is_active' => (bool) $offer->is_active,
            'notes' => $offer->notes,
        ])->values()->all();
    }
}
