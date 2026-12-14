<?php

namespace App\Filament\Pages;

use App\Filament\Support\NavigationGroup;
use App\Support\Calculators\CctvCompatibilityService;
use App\Support\Calculators\CctvEngineeringCalculator;
use Filament\Pages\Page;

class CctvEngineeringPage extends Page
{
    protected static ?string $navigationLabel = 'CCTV • HDD / UPS კალკულატორი';

    protected static ?string $title = 'CCTV საინჟინრო კალკულატორი';

    protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Calculators;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?int $navigationSort = 12;

    protected string $view = 'filament.pages.cctv-engineering';

    public array $settings = [
        'system_type' => 'ip',
        'days' => 14,
        'reserve_percent' => 20,
        'disk_usable_percent' => 100,
        'raid' => 'none',
        'max_hdd_tb' => 8,
        'runtime_hours' => 4,
        'nvr_watts' => 25,
        'switch_watts' => 10,
        'other_watts' => 0,
        'poe_efficiency_percent' => 88,
        'dc_psu_efficiency_percent' => 85,
        'headroom_percent' => 25,
        'ups_power_factor' => 0.7,
        'battery_voltage' => 12,
        'battery_dod_percent' => 80,
        'inverter_efficiency_percent' => 85,
    ];

    public array $groups = [[
        'count' => 5, 'megapixels' => 4, 'fps' => 15,
        'codec' => 'h265', 'bitrate_mbps' => 0, 'audio_mbps' => 0,
        'mode' => 'continuous', 'hours_per_day' => 24, 'motion_percent' => 35,
        'camera_watts' => 8, 'power_type' => 'poe', 'voltage' => 48,
    ]];

    public string $selectedRecorderKey = '';

    public function updatedSettings(mixed $value, string $key): void
    {
        if ($key !== 'system_type') {
            return;
        }

        $isAnalog = $value === 'analog';
        foreach ($this->groups as $index => $group) {
            $this->groups[$index]['power_type'] = $isAnalog ? 'dc' : 'poe';
            $this->groups[$index]['voltage'] = $isAnalog ? 12 : 48;
            $this->groups[$index]['camera_watts'] = $isAnalog ? 5 : 8;
        }

        $this->settings['switch_watts'] = $isAnalog ? 0 : 10;
        $this->settings['nvr_watts'] = $isAnalog ? 15 : 25;
        $this->selectedRecorderKey = '';
    }

    public function setRuntimePreset(float $hours): void
    {
        $this->settings['runtime_hours'] = max(0, min(72, $hours));
    }

    public function addGroup(): void
    {
        if (count($this->groups) < 32) {
            $isAnalog = ($this->settings['system_type'] ?? 'ip') === 'analog';
            $this->groups[] = [
                'count' => 1, 'megapixels' => 2, 'fps' => 15,
                'codec' => 'h265', 'bitrate_mbps' => 0, 'audio_mbps' => 0,
                'mode' => 'continuous', 'hours_per_day' => 24, 'motion_percent' => 35,
                'camera_watts' => $isAnalog ? 5 : 8,
                'power_type' => $isAnalog ? 'dc' : 'poe',
                'voltage' => $isAnalog ? 12 : 48,
            ];
        }
    }

    public function removeGroup(int $index): void
    {
        if (count($this->groups) > 1) {
            array_splice($this->groups, $index, 1);
        }
    }

    public function engineeringResult(): array
    {
        return app(CctvEngineeringCalculator::class)->calculate(
            array_merge($this->settings, ['groups' => $this->groups]),
        );
    }

    public function compatibilityResult(?array $engineering = null): array
    {
        $engineering ??= $this->engineeringResult();
        $firstCodec = strtolower((string) ($this->groups[0]['codec'] ?? 'h265'));
        $maxCameraMp = (float) collect($engineering['groups'] ?? [])->max('megapixels');

        return app(CctvCompatibilityService::class)->evaluate($engineering, [
            'system_type' => $this->settings['system_type'] ?? 'ip',
            'raid' => $this->settings['raid'] ?? 'none',
            'codec' => in_array($firstCodec, ['h264', 'h265', 'h265plus'], true) ? $firstCodec : 'h265',
            'max_camera_mp' => $maxCameraMp > 0 ? $maxCameraMp : 4.0,
            'selected_recorder_key' => $this->selectedRecorderKey,
        ]);
    }

    public function quoteEngineUrl(): string
    {
        $engineering = $this->engineeringResult();
        $maxCameraMp = (int) max(2, collect($engineering['groups'] ?? [])->max('megapixels'));
        $resolution = $maxCameraMp >= 8 ? '8mp' : ($maxCameraMp >= 4 ? '4mp' : '2mp');

        return QuoteEnginePage::getUrl([
            'cctv_tech' => ($this->settings['system_type'] ?? 'ip') === 'analog' ? 'analog' : 'ip',
            'cctv_cameras' => max(1, (int) ($engineering['camera_count'] ?? 4)),
            'cctv_mp' => $resolution,
            'cctv_days' => (int) ($this->settings['days'] ?? 14),
            'cctv_codec' => (string) ($this->groups[0]['codec'] ?? 'h265'),
            'cctv_raid' => (string) ($this->settings['raid'] ?? 'none'),
            'cctv_runtime' => (float) ($this->settings['runtime_hours'] ?? 0),
        ]);
    }
}
