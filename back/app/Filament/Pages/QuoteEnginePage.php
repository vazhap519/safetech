<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ContactLeadResource;
use App\Filament\Resources\EstimateResource;
use App\Filament\Support\NavigationGroup;
use App\Models\CameraPlan;
use App\Models\ContactLead;
use App\Models\Estimate;
use App\Models\Service;
use App\Support\Calculators\BarrierConfigurator;
use App\Support\Calculators\BarrierQuoteProfile;
use App\Support\Calculators\CalculatorProfileBuilder;
use App\Support\Calculators\CanonicalServiceCalculator;
use App\Support\Calculators\CctvEngineeringCalculator;
use App\Support\Estimators\ServiceQuoteCalculator;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class QuoteEnginePage extends Page
{
    protected static ?string $navigationLabel = 'Quote Engine';

    protected static ?string $title = 'SafeTech Quote Engine';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.pages.quote-engine';

    public ?int $serviceId = null;

    #[Locked]
    public ?int $contactLeadId = null;

    public string $clientName = '';

    public string $company = '';

    public string $phone = '';

    public string $email = '';

    public string $projectTitle = '';

    public string $location = '';

    public string $internalNotes = '';

    public string $clientNote = '';

    public string $projectSize = '';

    public string $propertyType = '';

    public string $packageKey = '';

    public float $laborPrice = 0;

    public float $discountPercentage = 0;

    /** @var array<int, array<string, mixed>> */
    public array $manualItems = [];

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, array<string, mixed>> */
    public array $componentOverrides = [];

    public function mount(): void
    {
        $leadId = request()->integer('contact_lead');
        if ($leadId > 0) {
            $lead = ContactLead::query()->findOrFail($leadId);
            abort_unless(ContactLeadResource::canEdit($lead) && EstimateResource::canCreate(), 403);
            $this->contactLeadId = $lead->getKey();
            $this->clientName = (string) $lead->name;
            $this->phone = (string) $lead->phone;
            $this->email = (string) $lead->email;
            $this->company = (string) $lead->company;
            $this->location = (string) $lead->address;
        }

        $cameraPlanId = request()->integer('camera_plan');
        if ($cameraPlanId > 0) {
            $plan = CameraPlan::query()->find($cameraPlanId);
            $cameraService = Service::query()
                ->published()
                ->where('slug', 'security-camera-installation')
                ->first();

            if ($plan && $cameraService) {
                $this->serviceId = (int) $cameraService->getKey();
                $this->resetServiceState();
                $this->clientName = (string) $plan->contact_name;
                $this->phone = (string) $plan->contact_phone;
                $this->email = (string) ($plan->contact_email ?? '');
                $this->projectTitle = (string) $plan->title;
                $this->values['camera_count'] = max(1, count($plan->layout['cameras'] ?? []));
                $this->values['recording_days'] = (int) ($plan->layout['recordingDays'] ?? 30);
                $this->values['storage_reserve_percent'] = (float) ($plan->layout['storageReservePercent'] ?? 20);
                $groups = collect($plan->layout['cameras'] ?? [])->map(fn (array $camera): array => [
                    'count' => 1,
                    'megapixels' => $camera['megapixels'] ?? 4,
                    'fps' => $camera['fps'] ?? 15,
                    'codec' => $camera['codec'] ?? 'h265',
                    'bitrate_mbps' => $camera['bitrateMbps'] ?? 0,
                    'audio_mbps' => $camera['audioMbps'] ?? 0,
                    'mode' => $camera['recordingMode'] ?? 'continuous',
                    'hours_per_day' => $camera['hoursPerDay'] ?? 24,
                    'motion_percent' => $camera['motionPercent'] ?? 35,
                ])->all();
                $engineering = app(CctvEngineeringCalculator::class)->calculate([
                    'days' => $this->values['recording_days'],
                    'reserve_percent' => $this->values['storage_reserve_percent'],
                    'groups' => $groups,
                ]);
                $this->values['required_storage_tb'] = $engineering['storage_required_tb'];
                $this->values['video_bandwidth_mbps'] = $engineering['video_peak_mbps'];

                return;
            }
        }

        $services = $this->services();
        $first = $services->firstWhere('slug', $lead->service_slug ?? null) ?? $services->first();

        if ($first) {
            $this->serviceId = (int) $first->getKey();
            $this->resetServiceState();
        }
    }

    public function updatedServiceId(): void
    {
        $this->resetServiceState();
    }

    /** @return array<int, string> */
    public function serviceOptions(): array
    {
        return $this->services()
            ->mapWithKeys(fn (Service $service): array => [
                (int) $service->getKey() => trim((string) ($service->name ?: $service->title ?: $service->slug)),
            ])
            ->all();
    }

    public function service(): ?Service
    {
        if (! $this->serviceId) {
            return null;
        }

        return Service::query()->find($this->serviceId);
    }

    /** @return array<string, mixed> */
    public function profile(): array
    {
        $service = $this->service();

        if (! $service) {
            return [];
        }

        if (BarrierQuoteProfile::matches((string) $service->slug, (string) $service->name)) {
            $service = clone $service;
            $service->setAttribute(
                'lead_form',
                app(ServiceQuoteCalculator::class)->config($service),
            );
        }

        return app(CalculatorProfileBuilder::class)->build($service, 'ka');
    }

    public function updatedValues(mixed $value, string $key): void
    {
        $service = $this->service();

        if (! $service || ! BarrierQuoteProfile::matches((string) $service->slug, (string) $service->name)) {
            return;
        }

        $this->values = (new BarrierConfigurator)->normalize($this->values, $key);
    }

    /** @return array<string, mixed> */
    public function quote(): array
    {
        $service = $this->service();

        if (! $service) {
            return $this->emptyQuote();
        }

        $quote = app(ServiceQuoteCalculator::class)->calculate($service, [
            'values' => $this->values,
            'project_size' => $this->projectSize,
            'property_type' => $this->propertyType,
            'package' => $this->packageKey,
            'labor_price' => $this->laborPrice,
            'discount_percentage' => $this->discountPercentage,
            'component_overrides' => $this->componentOverrides,
        ]);

        return $this->withManualItems($quote);
    }

    public function setComponentValue(string $key, string $field, mixed $value): void
    {
        if (! in_array($field, ['selected', 'quantity', 'purchase_price', 'markup_percentage', 'sale_price'], true)) {
            return;
        }

        $this->componentOverrides[$key] ??= [];

        if ($field === 'selected') {
            $this->componentOverrides[$key][$field] = filter_var($value, FILTER_VALIDATE_BOOLEAN);

            return;
        }

        if ($value === '' || $value === null) {
            unset($this->componentOverrides[$key][$field]);

            return;
        }

        if (is_numeric($value)) {
            $number = max(0, (float) $value);
            $this->componentOverrides[$key][$field] = $field === 'markup_percentage'
                ? min(1000, $number)
                : round($number, 2);
        }
    }

    public function addManualItem(): void
    {
        $this->manualItems[] = [
            'category' => 'equipment',
            'label' => '',
            'quantity' => 1,
            'unit' => 'pcs',
            'purchase_price' => 0,
            'markup_percentage' => 60,
        ];
    }

    public function removeManualItem(int $index): void
    {
        if (! array_key_exists($index, $this->manualItems)) {
            return;
        }

        unset($this->manualItems[$index]);
        $this->manualItems = array_values($this->manualItems);
    }

    /** @return array<int, array<string, mixed>> */
    public function normalizedManualItems(): array
    {
        return collect($this->manualItems)
            ->map(function (array $item): array {
                $quantity = max(0, (float) ($item['quantity'] ?? 0));
                $purchase = max(0, (float) ($item['purchase_price'] ?? 0));
                $markup = min(1000, max(0, (float) ($item['markup_percentage'] ?? 0)));
                $sale = round($purchase * (1 + $markup / 100), 2);

                return [
                    'category' => (string) ($item['category'] ?? 'other'),
                    'label' => trim((string) ($item['label'] ?? '')),
                    'quantity' => round($quantity, 2),
                    'unit' => (string) ($item['unit'] ?? 'pcs'),
                    'purchase_price' => round($purchase, 2),
                    'markup_percentage' => round($markup, 2),
                    'sale_price' => round($sale, 2),
                    'cost_total' => round($purchase * $quantity, 2),
                    'sale_total' => round($sale * $quantity, 2),
                ];
            })
            ->filter(fn (array $item): bool => $item['label'] !== '' && $item['quantity'] > 0)
            ->values()
            ->all();
    }

    /** @return array<string, float> */
    public function manualTotals(): array
    {
        $items = $this->normalizedManualItems();
        $cost = round((float) collect($items)->sum('cost_total'), 2);
        $sale = round((float) collect($items)->sum('sale_total'), 2);

        return ['cost' => $cost, 'sale' => $sale, 'profit' => round($sale - $cost, 2)];
    }

    public function syncCatalog(): void
    {
        $count = app(ServiceQuoteCalculator::class)->syncCatalog($this->serviceId);

        Notification::make()
            ->title($count > 0 ? "{$count} კატალოგის პოზიცია დაემატა" : 'კატალოგი უკვე სინქრონულია')
            ->body('არსებული ფასები და მომწოდებლის მონაცემები არ შეცვლილა.')
            ->success()
            ->send();
    }

    public function saveQuote(): mixed
    {
        if ($this->contactLeadId !== null) {
            $lead = ContactLead::query()->findOrFail($this->contactLeadId);
            abort_unless(ContactLeadResource::canEdit($lead) && EstimateResource::canCreate(), 403);
        }

        $service = $this->service();

        if (! $service) {
            Notification::make()
                ->title('აირჩიეთ სერვისი')
                ->danger()
                ->send();

            return null;
        }

        $quote = $this->quote();
        $calculation = $quote['calculation'];
        $calculation['client_note'] = trim($this->clientNote);
        $calculation['project_title'] = trim($this->projectTitle);
        $calculation['location'] = trim($this->location);
        $calculation['components_internal'] = $quote['components'];
        $manualItems = $this->normalizedManualItems();

        $estimate = Estimate::query()->create([
            'contact_lead_id' => $this->contactLeadId,
            'client_name' => trim($this->clientName) ?: null,
            'company' => trim($this->company) ?: null,
            'email' => trim($this->email) ?: null,
            'phone' => trim($this->phone) ?: null,
            'project_type' => $this->legacyProjectType($service),
            'service_id' => $service->getKey(),
            'project_title' => trim($this->projectTitle) ?: null,
            'location' => trim($this->location) ?: null,
            'markup_rate' => 0,
            'discount_percentage' => $quote['discount_percentage'],
            'required_storage_tb' => 0,
            'cost_total' => $quote['known_cost_total'],
            'markup_total' => $quote['profit_total'] ?? 0,
            'final_total' => $quote['final_total'],
            'profit_total' => $quote['profit_total'] ?? 0,
            'manual_items' => $manualItems,
            'configuration' => [
                'values' => $quote['values'],
                'project_size' => $quote['project_size'],
                'property_type' => $quote['property_type'],
                'package' => $quote['package'],
                'labor_price' => $this->laborPrice,
            ],
            'component_overrides' => $this->componentOverrides,
            'pricing_complete' => $quote['pricing_complete'],
            'calculation' => $calculation,
            'notes' => trim($this->internalNotes) ?: null,
            'created_by' => auth()->id(),
        ]);

        Notification::make()
            ->title("შეთავაზება {$estimate->estimate_number} შეიქმნა")
            ->body($quote['pricing_complete']
                ? 'ფასები სრულად არის შევსებული. PDF მზადაა.'
                : 'შეთავაზება შენახულია, მაგრამ ზოგ კომპონენტს თვითღირებულება ან გასაყიდი ფასი აკლია.')
            ->success()
            ->send();

        return redirect(EstimateResource::getUrl('edit', ['record' => $estimate]));
    }

    public function clientText(): string
    {
        $quote = $this->quote();
        $lines = [
            'SafeTech — კომერციული შეთავაზება',
        ];

        if (trim($this->projectTitle) !== '') {
            $lines[] = 'პროექტი: '.trim($this->projectTitle);
        }

        $lines[] = 'სერვისი: '.($quote['service_name'] ?? '—');

        if (trim($this->location) !== '') {
            $lines[] = 'ობიექტი: '.trim($this->location);
        }

        $lines[] = '';

        $clientLineItems = $quote['calculation']['line_items'] ?? [];
        foreach ($clientLineItems as $item) {
            $quantity = (float) ($item['quantity'] ?? 0);
            $total = (float) ($item['sell_total'] ?? 0);
            $lines[] = sprintf(
                '%s — %s × %.2f ₾ = %.2f ₾',
                (string) ($item['label'] ?? ''),
                rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.'),
                (float) ($item['sell_unit'] ?? 0),
                $total,
            );
        }

        $lines[] = '';
        $clientFinalTotal = (float) ($quote['final_total'] ?? 0);
        $lines[] = 'სულ: '.number_format($clientFinalTotal, 2, '.', ' ').' ₾';

        if (trim($this->clientNote) !== '') {
            $lines[] = trim($this->clientNote);
        }

        $lines[] = 'საბოლოო ღირებულება დასტურდება ტექნიკური შეფასებისა და საბოლოო კომპლექტაციის შემდეგ.';

        return implode("\n", $lines);
    }

    private function resetServiceState(): void
    {
        $service = $this->service();

        if (! $service) {
            $this->values = [];
            $this->projectSize = '';
            $this->propertyType = '';
            $this->packageKey = '';
            $this->laborPrice = 0;
            $this->discountPercentage = 0;
            $this->componentOverrides = [];
            $this->manualItems = [];

            return;
        }

        $profile = $this->profile();
        $config = app(ServiceQuoteCalculator::class)->config($service);
        $pricing = is_array($config['pricing'] ?? null) ? $config['pricing'] : [];

        $this->values = app(ServiceQuoteCalculator::class)->initialValues($service);
        $this->projectSize = (string) ($profile['projectSize']['options'][0]['value'] ?? '');
        $this->propertyType = (string) ($profile['propertyType']['options'][0]['value'] ?? '');
        $this->packageKey = (string) (
            collect($profile['packages'] ?? [])->firstWhere('recommended', true)['key']
            ?? ($profile['packages'][0]['key'] ?? '')
        );
        $this->laborPrice = round(max(0, (float) ($pricing['labor_price'] ?? 0)), 2);
        $this->discountPercentage = round(min(100, max(0, (float) ($pricing['discount_percentage'] ?? 0))), 2);
        $this->componentOverrides = [];
        $this->manualItems = [];
    }

    private function services()
    {
        $builder = app(CalculatorProfileBuilder::class);

        return Service::query()
            ->published()
            ->whereIn('slug', CanonicalServiceCalculator::slugs())
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (Service $service): bool => $builder->enabled($service))
            ->values();
    }

    /** @param array<string, mixed> $quote @return array<string, mixed> */
    private function withManualItems(array $quote): array
    {
        $manualItems = $this->normalizedManualItems();
        if ($manualItems === []) {
            return $quote;
        }

        $manualCost = 0.0;
        $manualSale = 0.0;
        $manualLabor = 0.0;
        $manualComponents = 0.0;

        foreach ($manualItems as $item) {
            $manualCost += (float) $item['cost_total'];
            $manualSale += (float) $item['sale_total'];
            if ($item['category'] === 'labor') {
                $manualLabor += (float) $item['sale_total'];
            } else {
                $manualComponents += (float) $item['sale_total'];
            }

            $quote['calculation']['line_items'][] = [
                'label' => $item['label'],
                'quantity' => $item['quantity'],
                'unit' => $item['unit'],
                'unit_cost' => $item['purchase_price'],
                'markup_percentage' => $item['markup_percentage'],
                'sell_unit' => $item['sale_price'],
                'cost_total' => $item['cost_total'],
                'sell_total' => $item['sale_total'],
                'category' => $item['category'],
                'manual' => true,
            ];
        }

        $quote['component_subtotal'] = round((float) ($quote['component_subtotal'] ?? 0) + $manualComponents, 2);
        $quote['labor_subtotal'] = round((float) ($quote['labor_subtotal'] ?? 0) + $manualLabor, 2);
        $quote['subtotal_before_discount'] = round((float) ($quote['subtotal_before_discount'] ?? 0) + $manualSale, 2);
        $quote['final_total'] = round((float) ($quote['final_total'] ?? 0) + $manualSale, 2);
        $quote['known_cost_total'] = round((float) ($quote['known_cost_total'] ?? 0) + $manualCost, 2);

        if ($quote['profit_total'] !== null) {
            $quote['profit_total'] = round((float) $quote['profit_total'] + $manualSale - $manualCost, 2);
            $quote['gross_margin_percentage'] = $quote['final_total'] > 0
                ? round($quote['profit_total'] / $quote['final_total'] * 100, 2)
                : 0.0;
        }

        $quote['calculation']['financial'] = array_merge(
            $quote['calculation']['financial'] ?? [],
            [
                'service_subtotal' => $quote['service_subtotal'] ?? 0,
                'component_subtotal' => $quote['component_subtotal'],
                'labor_subtotal' => $quote['labor_subtotal'],
                'discount_amount' => $quote['discount_amount'] ?? 0,
                'final_total' => $quote['final_total'],
                'known_cost_total' => $quote['known_cost_total'],
                'profit_total' => $quote['profit_total'],
                'gross_margin_percentage' => $quote['gross_margin_percentage'],
            ],
        );

        return $quote;
    }

    private function legacyProjectType(Service $service): string
    {
        $haystack = mb_strtolower($service->slug.' '.$service->name);

        return match (true) {
            str_contains($haystack, 'cctv'), str_contains($haystack, 'camera'), str_contains($haystack, 'კამერ') => 'cctv',
            str_contains($haystack, 'network'), str_contains($haystack, 'wifi'), str_contains($haystack, 'ქსელ') => 'network',
            default => 'service',
        };
    }

    /** @return array<string, mixed> */
    private function emptyQuote(): array
    {
        return [
            'service_name' => '',
            'components' => [],
            'calculation' => ['line_items' => []],
            'final_total' => 0,
            'known_cost_total' => 0,
            'profit_total' => null,
            'gross_margin_percentage' => null,
            'discount_percentage' => 0,
            'pricing_complete' => false,
            'missing_cost_count' => 0,
            'missing_sale_count' => 0,
        ];
    }
}
