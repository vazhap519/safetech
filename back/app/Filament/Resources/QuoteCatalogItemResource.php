<?php

namespace App\Filament\Resources;

use App\Filament\Resources\QuoteCatalogItemResource\Pages;
use App\Filament\Support\NavigationGroup;
use App\Models\QuoteCatalogItem;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class QuoteCatalogItemResource extends Resource
{
    protected static ?string $model = QuoteCatalogItem::class;

    protected static ?string $navigationLabel = 'Quote Catalog / თვითღირებულებები';

    protected static ?string $modelLabel = 'კატალოგის პოზიცია';

    protected static ?string $pluralModelLabel = 'Quote Catalog';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?int $navigationSort = 16;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('კომპონენტი')->schema([
                Select::make('service_id')
                    ->label('სერვისი')
                    ->relationship('service', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                TextInput::make('component_key')
                    ->label('კომპონენტის გასაღები')
                    ->helperText('უნდა ემთხვეოდეს სერვისის კონფიგურატორის key-ს.')
                    ->required(),
                TextInput::make('name')->label('დასახელება')->required(),
                Select::make('category')->label('კატეგორია')->options([
                    'camera' => 'კამერა',
                    'recorder' => 'NVR / DVR',
                    'storage' => 'დისკი / საცავი',
                    'network' => 'ქსელი / PoE',
                    'cabling' => 'კაბელი',
                    'power' => 'UPS / კვება',
                    'intercom' => 'დომოფონი',
                    'lock' => 'საკეტი',
                    'accessory' => 'აქსესუარი',
                    'server' => 'სერვერი',
                    'kit' => 'მზა კომპლექტი',
                    'labor' => 'სამუშაო',
                    'other' => 'სხვა',
                ])->default('other')->required(),
                Toggle::make('is_active')->label('აქტიური')->default(true),
            ])->columns(2),

            Section::make('მომწოდებელი და მოდელი')->schema([
                TextInput::make('brand')->label('ბრენდი'),
                TextInput::make('model')->label('მოდელი'),
                TextInput::make('sku')->label('SKU / არტიკული'),
                Select::make('supplier_id')->label('მომწოდებელი')
                    ->relationship('supplierRelation', 'name', fn ($query) => $query->where('is_active', true))
                    ->searchable()->preload()->createOptionForm([
                        TextInput::make('name')->label('დასახელება')->required(),
                        TextInput::make('contact_person')->label('საკონტაქტო პირი'),
                        TextInput::make('phone')->label('ტელეფონი'),
                        TextInput::make('email')->label('ელფოსტა')->email(),
                    ]),
                TextInput::make('supplier_url')
                    ->label('მომწოდებლის ბმული (მხოლოდ ადმინი)')
                    ->url()
                    ->maxLength(1000)
                    ->placeholder('https://shop.neotech.ge/... ან https://www.intellcom.ge/...')
                    ->columnSpanFull(),
                TextInput::make('warranty_months')
                    ->label('გარანტია (თვე)')
                    ->numeric()
                    ->minValue(0),
            ])->columns(2),

            Section::make('ტექნიკური თავსებადობა (კამერა / NVR / DVR / PoE / UPS)')
                ->description('შეავსეთ რეალური ტექნიკური ლიმიტები. კალკულატორი შეუთავსებელ მოდელს ავტომატურად გამორიცხავს.')
                ->schema([
                    Select::make('technical_specs.signal_type')
                        ->label('სისტემის ტიპი')
                        ->options([
                            'ip' => 'IP / PoE',
                            'analog' => 'ანალოგური HD-TVI/AHD/CVI',
                            'universal' => 'უნივერსალური (HDD / UPS / კაბელი)',
                        ]),
                    Select::make('technical_specs.recorder_type')
                        ->label('ჩამწერის ტიპი')
                        ->options([
                            'nvr' => 'NVR (მხოლოდ IP)',
                            'dvr' => 'DVR / XVR (ანალოგური)',
                        ]),
                    TextInput::make('technical_specs.channels')->label('არხები')->numeric()->minValue(1),
                    TextInput::make('technical_specs.poe_ports')->label('PoE პორტები')->numeric()->minValue(0),
                    TextInput::make('technical_specs.poe_budget_watts')->label('PoE ბიუჯეტი')->suffix('W')->numeric()->minValue(0),
                    TextInput::make('technical_specs.incoming_bandwidth_mbps')->label('Incoming bandwidth')->suffix('Mbps')->numeric()->minValue(1),
                    TextInput::make('technical_specs.max_resolution_mp')->label('მაქს. გარჩევადობა')->suffix('MP')->numeric()->minValue(1),
                    TextInput::make('technical_specs.sata_bays')->label('SATA bay')->numeric()->minValue(0),
                    TextInput::make('technical_specs.max_hdd_tb')->label('მაქს. HDD თითო bay-ზე')->suffix('TB')->numeric()->minValue(1),
                    TextInput::make('technical_specs.power_watts')->label('მოხმარება')->suffix('W')->numeric()->minValue(0),
                    TextInput::make('technical_specs.ups_va')->label('UPS VA')->suffix('VA')->numeric()->minValue(0),
                    TextInput::make('technical_specs.ups_watts')->label('UPS გამომავალი')->suffix('W')->numeric()->minValue(0),
                    TextInput::make('technical_specs.battery_wh')->label('ბატარეის ენერგია')->suffix('Wh')->numeric()->minValue(0),
                    Select::make('technical_specs.raid_levels')->label('RAID მხარდაჭერა')->multiple()->options([
                        'none' => 'RAID-ის გარეშე',
                        'raid1' => 'RAID 1',
                        'raid5' => 'RAID 5',
                        'raid6' => 'RAID 6',
                        'raid10' => 'RAID 10',
                    ]),
                    Select::make('technical_specs.codecs')->label('Codec-ები')->multiple()->options([
                        'h264' => 'H.264',
                        'h265' => 'H.265',
                        'h265plus' => 'H.265+',
                    ]),
                    Toggle::make('technical_specs.onvif')->label('ONVIF მხარდაჭერა')->default(true),
                    Toggle::make('technical_specs.supports_external_battery')->label('გარე აკუმულატორის მხარდაჭერა (გრძელი ავტონომია)'),
                ])
                ->columns(3),

            Section::make('ფასი და მოგება')
                ->description('თუ გასაყიდი ფასი ცარიელია, Quote Engine გამოიყენებს: შესყიდვის ფასი × კურსი ლარში × (1 + ფასნამატი / 100). ფიქსირებული გასაყიდი ფასი ყოველთვის GEL-შია.')
                ->schema([
                    TextInput::make('purchase_price')
                        ->label('შესყიდვის ფასი')
                        ->numeric()
                        ->minValue(0),
                    Select::make('currency')->label('შესყიდვის ვალუტა')->options([
                        'GEL' => 'GEL — ლარი', 'USD' => 'USD — დოლარი', 'EUR' => 'EUR — ევრო',
                        'GBP' => 'GBP — ფუნტი', 'TRY' => 'TRY — ლირა', 'CNY' => 'CNY — იუანი',
                    ])->default('GEL')->required()->live(),
                    TextInput::make('exchange_rate')->label('კურსი ლარში')->numeric()->minValue(0.000001)
                        ->default(1)->required()->helperText('1 ერთეული არჩეული ვალუტა რამდენ ლარს უდრის.'),
                    TextInput::make('markup_percentage')
                        ->label('ფასნამატი')
                        ->suffix('%')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(1000)
                        ->default(60)
                        ->required(),
                    TextInput::make('sale_price')
                        ->label('ფიქსირებული გასაყიდი ფასი')
                        ->prefix('₾')
                        ->numeric()
                        ->minValue(0)
                        ->helperText('დატოვე ცარიელი, თუ ფასი ავტომატურად უნდა დაითვალოს ფასნამატიდან.'),
                    TextInput::make('stock_quantity')->label('მარაგი')->numeric()->minValue(0),
                    Textarea::make('notes')->label('შიდა შენიშვნა')->rows(3),
                ])
                ->columns(2),
            Section::make('მომწოდებლების შეთავაზებები')
                ->description('შეინახეთ ერთი კომპონენტის რამდენიმე მომწოდებლის ფასი, მარაგი და მიწოდების პირობები. საუკეთესო შეთავაზება შეგიძლიათ ზედა მოქმედებიდან აირჩიოთ.')
                ->visibleOn('edit')
                ->schema([
                    Repeater::make('supplierOffers')
                        ->label('შეთავაზებები')
                        ->relationship()
                        ->schema([
                            Select::make('supplier_id')->label('მომწოდებელი')
                                ->relationship('supplier', 'name', fn ($query) => $query->where('is_active', true))
                                ->searchable()->preload()->required()->distinct(),
                            TextInput::make('product_url')->label('პროდუქტის ბმული')->url()->maxLength(1000)->columnSpanFull(),
                            TextInput::make('purchase_price')->label('შესყიდვის ფასი')->numeric()->minValue(0)->required(),
                            Select::make('currency')->label('ვალუტა')->options([
                                'GEL' => 'GEL', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP',
                                'TRY' => 'TRY', 'CNY' => 'CNY',
                            ])->default('GEL')->required(),
                            TextInput::make('exchange_rate')->label('კურსი ლარში')->numeric()->minValue(0.000001)->default(1)->required(),
                            TextInput::make('stock_quantity')->label('მარაგი')->numeric()->minValue(0),
                            TextInput::make('minimum_order_quantity')->label('მინ. შეკვეთა')->numeric()->minValue(0.01)->default(1)->required(),
                            TextInput::make('lead_time_days')->label('მიწოდება')->suffix('დღე')->integer()->minValue(0),
                            DatePicker::make('valid_until')->label('ფასი მოქმედებს თარიღამდე')->native(false),
                            Toggle::make('is_active')->label('აქტიური')->default(true),
                            Textarea::make('notes')->label('შენიშვნა')->rows(2)->columnSpanFull(),
                        ])
                        ->columns(3)
                        ->defaultItems(0)
                        ->addActionLabel('მომწოდებლის შეთავაზების დამატება')
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => filled($state['purchase_price'] ?? null)
                            ? ($state['purchase_price'].' '.($state['currency'] ?? 'GEL'))
                            : 'ახალი შეთავაზება')
                        ->columnSpanFull(),
                ]),
            Section::make('ფასების ისტორია')
                ->visibleOn('edit')
                ->schema([
                    Placeholder::make('price_history')
                        ->label('ბოლო ცვლილებები')
                        ->content(fn (?QuoteCatalogItem $record): array => $record?->priceHistory()
                            ->limit(10)->get()->map(fn ($row): string => sprintf(
                                '%s · %s · შესყიდვა: %s %s · კურსი: %s · მარჟა: %s%% · გაყიდვა: %s GEL',
                                $row->effective_at?->format('Y-m-d H:i') ?? '—',
                                $row->supplier ?: 'მომწოდებელი უცნობია',
                                $row->purchase_price ?? '—',
                                $row->currency ?: 'GEL',
                                $row->exchange_rate ?: 1,
                                $row->markup_percentage,
                                $row->sale_price ?? 'ავტომატური',
                            ))->all() ?? []),
                    Placeholder::make('price_chart')
                        ->label('გასაყიდი ფასის დინამიკა')
                        ->content(fn (?QuoteCatalogItem $record): HtmlString => self::priceChart($record)),
                ]),
        ]);
    }

    public static function priceReview(QuoteCatalogItem $record): string
    {
        $sale = $record->effectiveSalePrice();
        $cost = round((float) $record->purchase_price * (float) $record->exchange_rate, 2);

        return match (true) {
            $sale <= 0 => 'სავიტრინო ფასი აკლია',
            $cost <= 0 => 'შესყიდვა გადასამოწმებელია',
            $sale === $cost => 'ფასები ემთხვევა',
            $sale < $cost => 'გაყიდვა შესყიდვაზე დაბალია',
            default => 'დადებითი სხვაობა',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('service.name')->label('სერვისი')->searchable()->sortable(),
                TextColumn::make('name')->label('კომპონენტი')->searchable()->sortable(),
                TextColumn::make('brand')->label('ბრენდი')->toggleable(),
                TextColumn::make('model')->label('მოდელი')->searchable()->toggleable(),
                TextColumn::make('sku')->label('SKU')->searchable()->toggleable(),
                TextColumn::make('supplierRelation.name')->label('მომწოდებელი')->searchable()->toggleable(),
                TextColumn::make('supplier_url')
                    ->label('მომწოდებლის ბმული')
                    ->formatStateUsing(fn (?string $state): string => $state ? 'ბმული ↗' : '—')
                    ->url(fn (QuoteCatalogItem $record): ?string => $record->supplier_url ?: null, shouldOpenInNewTab: true)
                    ->color('primary')
                    ->toggleable(),
                TextColumn::make('supplier_offers_count')->counts('supplierOffers')->label('შეთავაზებები')->sortable(),
                TextColumn::make('supplier_comparison')
                    ->label('მომწოდებლების შედარება')
                    ->state(function (QuoteCatalogItem $record): string {
                        $offers = $record->supplierOffers
                            ->sortBy(fn ($offer): float => $offer->costInGel())->values();
                        if ($offers->isEmpty()) {
                            return 'ხელმისაწვდომი შეთავაზება არ არის';
                        }
                        $best = $offers->first();
                        $highest = (float) $offers->max(fn ($offer): float => $offer->costInGel());
                        $saving = round(max(0, $highest - $best->costInGel()), 2);

                        return sprintf('%s · %.2f ₾%s', $best->supplier?->name ?? '—', $best->costInGel(), $saving > 0 ? " · დაზოგვა {$saving} ₾" : '');
                    })
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('price_review')
                    ->label('ფასების კონტროლი')
                    ->state(fn (QuoteCatalogItem $record): string => self::priceReview($record))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'დადებითი სხვაობა' ? 'success' : 'warning'),
                TextInputColumn::make('purchase_price')->label('შიდა შესყიდვა')->rules(['nullable', 'numeric', 'min:0'])->sortable(),
                TextColumn::make('currency')->label('ვალუტა')->badge()->sortable(),
                TextInputColumn::make('exchange_rate')->label('კურსი')->rules(['required', 'numeric', 'min:0.000001'])->sortable(),
                TextInputColumn::make('markup_percentage')->label('ფასნამატი %')->rules(['required', 'numeric', 'min:0', 'max:1000'])->sortable(),
                TextInputColumn::make('sale_price')->label('ფიქს. გაყიდვა ₾')->rules(['nullable', 'numeric', 'min:0'])->sortable(),
                TextColumn::make('effective_price')
                    ->label('სავიტრინო ფასი')
                    ->state(fn (QuoteCatalogItem $record): ?float => $record->effectiveSalePrice() > 0 ? $record->effectiveSalePrice() : null)
                    ->money('GEL')
                    ->placeholder('ფასი აკლია'),
                TextInputColumn::make('stock_quantity')->label('მარაგი')->rules(['nullable', 'numeric', 'min:0'])->sortable(),
                TextColumn::make('stock_status')
                    ->label('მარაგის სტატუსი')
                    ->state(fn (QuoteCatalogItem $record): string => match (true) {
                        $record->stock_quantity === null => 'უცნობია',
                        (float) $record->stock_quantity <= 0 => 'ამოწურულია',
                        (float) $record->stock_quantity <= 5 => 'დაბალია',
                        default => 'საკმარისია',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'ამოწურულია' => 'danger',
                        'დაბალია' => 'warning',
                        'საკმარისია' => 'success',
                        default => 'gray',
                    }),
                IconColumn::make('is_active')->label('აქტიური')->boolean(),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplierOffers' => fn ($offers) => $offers->available()->with('supplier')]))
            ->filters([
                SelectFilter::make('service_id')->label('სერვისი')->relationship('service', 'name'),
                SelectFilter::make('supplier_id')->label('მომწოდებელი')->relationship('supplierRelation', 'name'),
                Filter::make('unknown_stock')
                    ->label('მარაგი უცნობია')
                    ->query(fn ($query) => $query->whereNull('stock_quantity')),
                Filter::make('equal_gel_prices')
                    ->label('შესყიდვა და გაყიდვა ემთხვევა (GEL)')
                    ->query(fn ($query) => $query->where('currency', 'GEL')->where('exchange_rate', 1)
                        ->where('sale_price', '>', 0)->whereColumn('sale_price', 'purchase_price')),
                Filter::make('missing_price')
                    ->label('ფასი აკლია')
                    ->query(fn ($query) => $query->whereNull('purchase_price')->whereNull('sale_price')),
                Filter::make('out_of_stock')
                    ->label('მარაგი ამოიწურა')
                    ->query(fn ($query) => $query->whereNotNull('stock_quantity')->where('stock_quantity', '<=', 0)),
                Filter::make('low_stock')
                    ->label('დაბალი მარაგი (≤ 5)')
                    ->query(fn ($query) => $query->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', 5)),
                Filter::make('incomplete_pricing')
                    ->label('არასრული ფასის მონაცემები')
                    ->query(fn ($query) => $query->where(function ($query): void {
                        $query->whereNull('supplier_id')
                            ->orWhere(function ($query): void {
                                $query->whereNull('purchase_price')->whereNull('sale_price');
                            });
                    })),
                Filter::make('suspicious_pricing')
                    ->label('საეჭვო ფასი ან კურსი')
                    ->query(fn ($query) => $query->where(function ($query): void {
                        $query->where(function ($query): void {
                            $query->where('currency', '<>', 'GEL')->where('exchange_rate', '<=', 1);
                        })->orWhereRaw('sale_price IS NOT NULL AND purchase_price IS NOT NULL AND sale_price < (purchase_price * exchange_rate)');
                    })),
            ])
            ->defaultSort('updated_at', 'desc')
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuoteCatalogItems::route('/'),
            'create' => Pages\CreateQuoteCatalogItem::route('/create'),
            'edit' => Pages\EditQuoteCatalogItem::route('/{record}/edit'),
        ];
    }

    private static function priceChart(?QuoteCatalogItem $record): HtmlString
    {
        $history = $record?->priceHistory()->reorder()->latest('effective_at')->limit(24)->get()->reverse()->values() ?? collect();
        if ($history->isEmpty()) {
            return new HtmlString('<span class="text-sm text-gray-500">ფასის ისტორია ჯერ არ არის.</span>');
        }
        $values = $history->map(function ($row): float {
            if ((float) $row->sale_price > 0) {
                return (float) $row->sale_price;
            }

            return round((float) $row->purchase_price * (float) ($row->exchange_rate ?: 1)
                * (1 + (float) $row->markup_percentage / 100), 2);
        });
        $max = max(1, (float) $values->max());
        $bars = $values->map(function (float $value, int $index) use ($max, $history): string {
            $height = max(3, round($value / $max * 90, 1));
            $x = 8 + $index * 16;
            $y = 100 - $height;
            $label = e(($history[$index]->effective_at?->format('Y-m-d') ?? '').' · '.number_format($value, 2).' GEL');

            return "<rect x=\"{$x}\" y=\"{$y}\" width=\"10\" height=\"{$height}\" rx=\"2\" fill=\"#38bdf8\"><title>{$label}</title></rect>";
        })->implode('');
        $width = max(220, 20 + $values->count() * 16);

        return new HtmlString("<div style=\"overflow-x:auto\"><svg role=\"img\" aria-label=\"ფასის ისტორიის გრაფიკი\" width=\"{$width}\" height=\"115\" viewBox=\"0 0 {$width} 115\"><line x1=\"4\" y1=\"101\" x2=\"{$width}\" y2=\"101\" stroke=\"#64748b\"/>{$bars}</svg></div>");
    }
}
