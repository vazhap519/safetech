<?php

namespace App\Filament\Pages;

use App\Filament\Support\NavigationGroup;
use App\Support\Catalog\CatalogPriceImporter;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\Response;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

class CatalogPriceImportPage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationLabel = 'ფასების იმპორტი';

    protected static ?string $title = 'Quote Catalog ფასების იმპორტი';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?int $navigationSort = 18;

    protected string $view = 'filament.pages.catalog-price-import';

    public ?TemporaryUploadedFile $upload = null;

    /** @var array<int, array<string, mixed>> */
    public array $previewRows = [];

    public int $validRows = 0;

    public int $invalidRows = 0;

    public function updatedUpload(): void
    {
        $this->reset(['previewRows', 'validRows', 'invalidRows']);
    }

    public function previewImport(CatalogPriceImporter $importer): void
    {
        $this->validate(['upload' => ['required', 'file', 'max:10240']]);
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
        if ($this->previewRows === [] || $this->invalidRows > 0) {
            Notification::make()->title('ჯერ გაასწორეთ preview-ში ნაჩვენები შეცდომები')->danger()->send();

            return;
        }
        try {
            $count = $importer->import($this->previewRows);
            $this->reset(['upload', 'previewRows', 'validRows', 'invalidRows']);
            Notification::make()->title("განახლდა {$count} კატალოგის პოზიცია")->success()->send();
        } catch (RuntimeException $exception) {
            Notification::make()->title('იმპორტი ვერ შესრულდა')->body($exception->getMessage())->danger()->send();
        }
    }

    public function downloadTemplate(): Response
    {
        $header = 'component_key,service_slug,supplier,brand,model,sku,purchase_price,currency,exchange_rate,markup_percentage,sale_price,stock_quantity';
        $example = 'ip-camera-4mp,security-camera-installation,Example Supplier,Hikvision,DS-2CD,SKU-001,100,USD,2.70,60,,10';

        return response($header."\n".$example."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="quote-catalog-import-template.csv"',
        ]);
    }
}
