<?php

namespace App\Filament\Pages;

use App\Filament\Resources\QuoteCatalogItemResource;
use App\Filament\Support\NavigationGroup;
use App\Models\CatalogPriceImport;
use App\Models\QuoteCatalogItem;
use App\Support\Catalog\CatalogPriceImporter;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\Response;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogPriceImportPage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationLabel = 'ფასების იმპორტი';

    protected static ?string $title = 'Quote Catalog ფასების იმპორტი';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?int $navigationSort = 18;

    protected string $view = 'filament.pages.catalog-price-import';

    public static function canAccess(): bool
    {
        return auth()->user()?->canAccessPanel(Filament::getPanel('admin')) && QuoteCatalogItemResource::canViewAny();
    }

    public ?TemporaryUploadedFile $upload = null;

    /** @var array<int, array<string, mixed>> */
    #[Locked]
    public array $previewRows = [];

    #[Locked]
    public int $validRows = 0;

    #[Locked]
    public int $invalidRows = 0;

    public function updatedUpload(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->reset(['previewRows', 'validRows', 'invalidRows']);
    }

    public function previewImport(CatalogPriceImporter $importer): void
    {
        abort_unless(static::canAccess(), 403);
        $this->validate(['upload' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240']]);
        try {
            $preview = $importer->preview(
                $this->upload->getRealPath(),
                strtolower($this->upload->getClientOriginalExtension()),
            );
            $this->previewRows = $preview['rows'];
            $this->validRows = $preview['valid'];
            $this->invalidRows = $preview['invalid'];
            Notification::make()->title("შემოწმდა {$this->validRows} სწორი და {$this->invalidRows} შეცდომიანი სტრიქონი")
                ->color($this->invalidRows ? 'warning' : 'success')->send();
        } catch (RuntimeException $exception) {
            $this->reset(['previewRows', 'validRows', 'invalidRows']);
            Notification::make()->title('ფაილის შემოწმება ვერ შესრულდა')->body($exception->getMessage())->danger()->send();
        }
    }

    public function import(CatalogPriceImporter $importer): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->previewRows === [] || $this->invalidRows > 0) {
            Notification::make()->title('ჯერ გაასწორეთ preview-ში ნაჩვენები შეცდომები')->danger()->send();

            return;
        }
        try {
            $batch = $importer->importWithHistory($this->previewRows, $this->upload?->getClientOriginalName());
            $this->reset(['upload', 'previewRows', 'validRows', 'invalidRows']);
            Notification::make()->title("განახლდა {$batch->row_count} კატალოგის პოზიცია")->success()->send();
        } catch (RuntimeException $exception) {
            Notification::make()->title('იმპორტი ვერ შესრულდა')->body($exception->getMessage())->danger()->send();
        }
    }

    public function rollbackImport(int $importId, CatalogPriceImporter $importer): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            $count = $importer->rollback(CatalogPriceImport::query()->findOrFail($importId));
            Notification::make()->title("აღდგენილია {$count} პოზიციის წინა ფასი")->success()->send();
        } catch (RuntimeException $exception) {
            Notification::make()->title('Rollback ვერ შესრულდა')->body($exception->getMessage())->danger()->send();
        }
    }

    public function getImportHistoryProperty()
    {
        abort_unless(static::canAccess(), 403);
        $importer = app(CatalogPriceImporter::class);

        return CatalogPriceImport::query()->with(['importedBy', 'rolledBackBy'])->latest()->limit(20)->get()
            ->each(function (CatalogPriceImport $batch) use ($importer): void {
                $batch->setAttribute('rollback_blocker', $importer->rollbackBlocker($batch));
                $batch->setAttribute('rollback_summary', $importer->rollbackSummary($batch));
                $batch->setAttribute('change_summary', $importer->changeSummary($batch));
            });
    }

    public function downloadTemplate(): Response
    {
        abort_unless(static::canAccess(), 403);
        $header = 'component_key,service_slug,supplier,brand,model,sku,purchase_price,currency,exchange_rate,markup_percentage,sale_price,stock_quantity,offer_only,select_best,minimum_order_quantity,lead_time_days,valid_until';
        $example = 'ip-camera-4mp,security-camera-installation,Example Supplier,Hikvision,DS-2CD,SKU-001,100,USD,2.70,60,,10,1,1,1,3,2026-12-31';

        return response($header."\n".$example."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="quote-catalog-import-template.csv"',
        ]);
    }

    public function exportCatalogXlsx(): BinaryFileResponse|Response
    {
        abort_unless(static::canAccess(), 403);
        $headers = [
            'component_key', 'service_slug', 'supplier', 'brand', 'model', 'sku',
            'purchase_price', 'currency', 'exchange_rate', 'markup_percentage',
            'sale_price', 'stock_quantity', 'offer_only', 'select_best',
            'minimum_order_quantity', 'lead_time_days', 'valid_until', 'catalog_only',
        ];

        $items = QuoteCatalogItem::query()
            ->with(['service', 'supplierRelation'])
            ->where('is_active', true)
            ->orderBy('service_id')
            ->orderBy('component_key')
            ->get();

        $rows = $items->map(fn (QuoteCatalogItem $item): array => [
            $item->component_key,
            $item->service?->slug ?? '',
            $item->supplierRelation?->name ?? $item->supplier ?? '',
            $item->brand ?? '',
            $item->model ?? '',
            $item->sku ?? '',
            $item->purchase_price !== null ? (string) $item->purchase_price : '',
            $item->currency ?: 'GEL',
            (string) ($item->exchange_rate ?: '1'),
            (string) ($item->markup_percentage ?? '0'),
            $item->sale_price !== null ? (string) $item->sale_price : '',
            $item->stock_quantity !== null ? (string) $item->stock_quantity : '',
            '0',
            '0',
            '',
            '',
            '',
            '1',
        ])->all();

        if (! class_exists(XlsxWriter::class) || ! class_exists(\ZipArchive::class)) {
            $stream = fopen('php://temp', 'r+b');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers);
            foreach ($rows as $row) {
                fputcsv($stream, $row);
            }
            rewind($stream);
            $csv = (string) stream_get_contents($stream);
            fclose($stream);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="safetech-catalog-prices.csv"',
            ]);
        }

        $tempPath = tempnam(sys_get_temp_dir(), 'safetech-catalog-export-');
        $xlsxPath = $tempPath.'.xlsx';
        @unlink($tempPath);

        $writer = new XlsxWriter;
        $writer->openToFile($xlsxPath);
        $writer->addRow(Row::fromValues($headers));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return response()->download($xlsxPath, 'safetech-catalog-prices.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
