<?php

namespace App\Support\Calculators;

/**
 * Engineering estimates, not manufacturer-certified capacity or runtime ratings.
 * Storage uses decimal TB (1 TB = 10^12 bytes) and bitrate in Mbps (10^6 bits/s).
 */
final class CctvEngineeringCalculator
{
    /** @var array<int, int> */
    private const STANDARD_DISK_SIZES_TB = [1, 2, 4, 6, 8, 10, 12, 14, 16, 18, 20];

    /** @var array<int, int> */
    private const STANDARD_BATTERY_AH = [7, 9, 12, 18, 24, 33, 40, 45, 55, 65, 75, 100, 120, 150, 200];

    /** @var array<int, int> */
    private const STANDARD_UPS_VA = [600, 800, 1000, 1500, 2000, 3000, 5000, 6000, 10000];

    public function calculatePlan(array $layout): array
    {
        $groups = collect($layout['cameras'] ?? [])->map(fn (array $camera): array => [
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

        return $this->calculateGroups([
            'days' => (int) ($layout['recordingDays'] ?? 30),
            'reserve_percent' => (float) ($layout['storageReservePercent'] ?? 20),
            'groups' => $groups,
        ], 128);
    }

    public function calculate(array $input): array
    {
        return $this->calculateGroups($input, 32);
    }

    private function calculateGroups(array $input, int $limit): array
    {
        $days = $this->bounded($input['days'] ?? 14, 1, 365);
        $reserve = $this->bounded($input['reserve_percent'] ?? 20, 0, 100) / 100;
        $usableFraction = $this->bounded($input['disk_usable_percent'] ?? 100, 1, 100) / 100;
        $hasExplicitRuntime = array_key_exists('runtime_hours', $input) && is_numeric($input['runtime_hours']);
        $runtime = $hasExplicitRuntime && (float) $input['runtime_hours'] <= 0
            ? 0.0
            : $this->bounded($input['runtime_hours'] ?? 2, 0.1, 72);
        $batteryVoltage = $this->bounded($input['battery_voltage'] ?? 12, 6, 384);
        $dod = $this->bounded($input['battery_dod_percent'] ?? 80, 10, 100) / 100;
        $inverter = $this->bounded($input['inverter_efficiency_percent'] ?? 85, 30, 100) / 100;
        $powerFactor = $this->bounded($input['ups_power_factor'] ?? 0.7, 0.4, 1);
        $headroom = $this->bounded($input['headroom_percent'] ?? 25, 0, 100) / 100;
        $raid = in_array($input['raid'] ?? '', ['none', 'raid1', 'raid5'], true)
            ? (string) $input['raid']
            : 'none';
        $maxHddTb = (int) $this->bounded($input['max_hdd_tb'] ?? 8, 2, 20);
        $dcPsuEfficiency = array_key_exists('dc_psu_efficiency_percent', $input)
            ? $this->bounded($input['dc_psu_efficiency_percent'], 60, 100) / 100
            : 1.0;

        $groups = [];
        $storageBytes = $peakMbps = $watts = $poeWatts = $count = 0.0;
        $powerByVoltage = [];
        $hasPoeGroup = false;
        $hasDcGroup = false;

        foreach (array_slice(is_array($input['groups'] ?? null) ? $input['groups'] : [], 0, $limit) as $group) {
            if (! is_array($group)) {
                continue;
            }

            $qty = (int) $this->bounded($group['count'] ?? 0, 0, 256);
            if ($qty === 0) {
                continue;
            }

            $megapixels = $this->megapixels($group);
            $fps = $this->bounded($group['fps'] ?? 15, 1, 60);
            $codec = in_array($group['codec'] ?? '', ['h264', 'h265', 'h265plus'], true)
                ? $group['codec'] : 'h265';
            $codecFactor = ['h264' => 0.095, 'h265' => 0.06, 'h265plus' => 0.045][$codec];
            $manualBitrate = $this->bounded($group['bitrate_mbps'] ?? 0, 0, 128);
            $videoBitrate = $manualBitrate > 0
                ? $manualBitrate
                : max(0.4, $megapixels * $fps * $codecFactor);
            $audio = $this->bounded($group['audio_mbps'] ?? 0, 0, 1);
            $bitrate = $videoBitrate + $audio;
            $mode = in_array($group['mode'] ?? '', ['continuous', 'schedule', 'motion'], true)
                ? $group['mode'] : 'continuous';
            $hours = $mode === 'continuous' ? 24 : $this->bounded($group['hours_per_day'] ?? 12, 0, 24);
            $duty = $mode === 'motion'
                ? $this->bounded($group['motion_percent'] ?? 35, 0, 100) / 100
                : 1;
            $cameraWatts = $this->bounded($group['camera_watts'] ?? 8, 0, 120);
            $voltage = $this->bounded($group['voltage'] ?? 48, 5, 60);
            $poe = ($group['power_type'] ?? 'poe') === 'poe';
            $hasPoeGroup = $hasPoeGroup || $poe;
            $hasDcGroup = $hasDcGroup || ! $poe;

            // Mbps * 10^6 / 8 * 3600 * hours * days; recording duty applies only to disk.
            $groupBytes = $bitrate * 1000000 / 8 * 3600 * $hours * $days * $duty * $qty;
            $storageBytes += $groupBytes;
            $peakMbps += $bitrate * $qty;
            $watts += $cameraWatts * $qty;
            $poeWatts += $poe ? $cameraWatts * $qty : 0;
            $count += $qty;
            $key = $poe ? 'PoE (PSE)' : (string) $voltage.' V DC';
            $powerByVoltage[$key] = round(($powerByVoltage[$key] ?? 0) + $cameraWatts * $qty, 2);
            $groups[] = [
                'count' => $qty,
                'megapixels' => round($megapixels, 2),
                'codec' => $codec,
                'video_mbps_each' => round($videoBitrate, 2),
                'bitrate_source' => $manualBitrate > 0 ? 'manual' : 'estimated',
                'recording_hours_equivalent' => round($hours * $duty, 2),
                'storage_tb_raw' => round($groupBytes / 1e12, 3),
                'camera_watts_total' => round($cameraWatts * $qty, 2),
            ];
        }

        $systemType = in_array($input['system_type'] ?? '', ['ip', 'analog'], true)
            ? (string) $input['system_type']
            : (! $hasPoeGroup && $hasDcGroup ? 'analog' : 'ip');

        $nvr = $this->bounded($input['nvr_watts'] ?? 25, 0, 1000);
        $switch = $this->bounded($input['switch_watts'] ?? 10, 0, 1000);
        $other = $this->bounded($input['other_watts'] ?? 0, 0, 3000);
        // If a PoE switch/NVR is powered through UPS, its AC draw includes PoE output,
        // so camera watts must NOT be counted twice. Include AC conversion losses once.
        $poeEfficiency = $this->bounded($input['poe_efficiency_percent'] ?? 88, 50, 100) / 100;
        $nonPoeCameraWatts = $watts - $poeWatts;
        $acWatts = $nvr + $switch + $other + ($nonPoeCameraWatts / $dcPsuEfficiency) + ($poeWatts / $poeEfficiency);
        $requiredTb = $storageBytes / 1e12 * (1 + $reserve) / $usableFraction;
        $batteryWh = $runtime > 0 ? ($acWatts * $runtime / $inverter / $dod) : 0.0;
        $upsMinOutputWatts = $acWatts * (1 + $headroom);
        $upsMinVa = (int) ceil($upsMinOutputWatts / $powerFactor);

        $storagePlan = $this->buildStoragePlan($requiredTb, $raid, $maxHddTb);
        $upsRecommendation = $this->buildUpsRecommendation(
            acWatts: $acWatts,
            upsMinOutputWatts: $upsMinOutputWatts,
            upsMinVa: $upsMinVa,
            batteryWh: $batteryWh,
            runtime: $runtime,
            inverter: $inverter,
            dod: $dod,
            powerFactor: $powerFactor,
            cameraCount: (int) $count,
        );

        return [
            'system_type' => $systemType,
            'camera_count' => (int) $count,
            'groups' => $groups,
            'video_peak_mbps' => round($peakMbps, 2),
            'network_recommended_mbps' => round($peakMbps * 1.25, 2),
            'storage_raw_tb' => round($storageBytes / 1e12, 3),
            'storage_required_tb' => round($requiredTb, 3),
            'suggested_single_disk_tb' => $this->suggestedSingleDisk($requiredTb),
            'storage_plan' => $storagePlan,
            'poe_load_watts' => round($poeWatts, 2),
            'poe_budget_watts' => round($poeWatts * (1 + $headroom), 1),
            'power_by_voltage' => $powerByVoltage,
            'ac_load_watts' => round($acWatts, 1),
            'ups_min_output_watts' => round($upsMinOutputWatts, 1),
            'ups_min_va' => $upsMinVa,
            'battery_nominal_wh' => round($batteryWh, 1),
            'battery_nominal_ah' => round($batteryWh / $batteryVoltage, 1),
            'battery_voltage' => $batteryVoltage,
            'runtime_hours' => $runtime,
            'ups_recommendation' => $upsRecommendation,
            'notes' => [
                'Bitrate not entered: estimate only. Confirm real codec, scene complexity and device bitrate.',
                'Storage includes reserve and usable-disk adjustment; confirm NVR SATA bays, maximum drive size and RAID topology.',
                'Battery Ah and UPS VA are planning estimates, not a compatible UPS model. Check the manufacturer runtime curve, battery chemistry and discharge limits.',
                'PoE cameras draw power through the switch/NVR: their consumption is counted only once in the AC estimate.',
                '12/24 V DC must match device specifications; 48 V PoE is negotiated per standard. Never wire UPS battery voltage directly to a PoE camera.',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function buildStoragePlan(float $requiredTb, string $raid, int $maxHddTb): array
    {
        if ($requiredTb <= 0) {
            return [
                'raid' => $raid,
                'max_hdd_tb' => $maxHddTb,
                'recommended_disk_tb' => null,
                'disk_count' => 0,
                'min_sata_bays' => 1,
                'total_installed_tb' => 0.0,
                'usable_installed_tb' => 0.0,
                'disks_8tb_equivalent' => 0,
                'label_ka' => 'კამერები არ არის არჩეული',
                'label_en' => 'No cameras selected',
            ];
        }

        $allowedSizes = array_values(array_filter(
            self::STANDARD_DISK_SIZES_TB,
            fn (int $size): bool => $size <= $maxHddTb,
        ));
        if ($allowedSizes === []) {
            $allowedSizes = [$maxHddTb];
        }

        if ($raid === 'raid1') {
            $singlePair = null;
            foreach ($allowedSizes as $size) {
                if ($size >= $requiredTb) {
                    $singlePair = $size;
                    break;
                }
            }
            if ($singlePair !== null) {
                $recommendedDiskTb = $singlePair;
                $diskCount = 2;
            } else {
                $pairs = (int) ceil($requiredTb / $maxHddTb);
                $recommendedDiskTb = $maxHddTb;
                $diskCount = $pairs * 2;
            }
            $usableInstalledTb = (float) (($diskCount / 2) * $recommendedDiskTb);
            $disks8TbEquivalent = 2 * (int) ceil($requiredTb / 8);
        } elseif ($raid === 'raid5') {
            $threeDiskSize = null;
            foreach ($allowedSizes as $size) {
                if ((2 * $size) >= $requiredTb) {
                    $threeDiskSize = $size;
                    break;
                }
            }
            if ($threeDiskSize !== null) {
                $recommendedDiskTb = $threeDiskSize;
                $diskCount = 3;
            } else {
                $dataDisks = max(2, (int) ceil($requiredTb / $maxHddTb));
                $recommendedDiskTb = $maxHddTb;
                $diskCount = $dataDisks + 1;
            }
            $usableInstalledTb = (float) (($diskCount - 1) * $recommendedDiskTb);
            $disks8TbEquivalent = max(3, (int) ceil($requiredTb / 8) + 1);
        } else {
            $singleDisk = null;
            foreach ($allowedSizes as $size) {
                if ($size >= $requiredTb) {
                    $singleDisk = $size;
                    break;
                }
            }
            if ($singleDisk !== null) {
                $recommendedDiskTb = $singleDisk;
                $diskCount = 1;
            } else {
                $diskCount = (int) ceil($requiredTb / $maxHddTb);
                $recommendedDiskTb = $maxHddTb;
            }
            $usableInstalledTb = (float) ($diskCount * $recommendedDiskTb);
            $disks8TbEquivalent = (int) ceil($requiredTb / 8);
        }

        $totalInstalledTb = (float) ($diskCount * $recommendedDiskTb);
        $minSataBays = max(1, $diskCount);
        $raidLabel = match ($raid) {
            'raid1' => ' (RAID 1)',
            'raid5' => ' (RAID 5)',
            default => '',
        };

        return [
            'raid' => $raid,
            'max_hdd_tb' => $maxHddTb,
            'recommended_disk_tb' => $recommendedDiskTb,
            'disk_count' => $diskCount,
            'min_sata_bays' => $minSataBays,
            'total_installed_tb' => round($totalInstalledTb, 1),
            'usable_installed_tb' => round($usableInstalledTb, 1),
            'disks_8tb_equivalent' => $disks8TbEquivalent,
            'label_ka' => "{$diskCount} × {$recommendedDiskTb} TB HDD{$raidLabel}",
            'label_en' => "{$diskCount} × {$recommendedDiskTb} TB HDD{$raidLabel}",
        ];
    }

    /** @return array<string, mixed> */
    private function buildUpsRecommendation(
        float $acWatts,
        float $upsMinOutputWatts,
        int $upsMinVa,
        float $batteryWh,
        float $runtime,
        float $inverter,
        float $dod,
        float $powerFactor,
        int $cameraCount,
    ): array {
        $ah12v = round($batteryWh / 12, 1);
        $ah24v = round($batteryWh / 24, 1);
        $ah48v = round($batteryWh / 48, 1);

        $internal1000Runtime = ($acWatts > 0 && $acWatts <= 600)
            ? round(108 * $inverter * $dod / $acWatts, 2)
            : 0.0;
        $internal2000Runtime = ($acWatts > 0 && $acWatts <= 1200)
            ? round(216 * $inverter * $dod / $acWatts, 2)
            : 0.0;

        if ($runtime <= 0 || $acWatts <= 0 || $cameraCount <= 0) {
            return [
                'tier' => 'none',
                'requires_external_battery' => false,
                'recommended_ups_va' => 0,
                'recommended_ups_watts' => 0,
                'recommended_bus_voltage' => 12,
                'battery_ah_12v' => 0.0,
                'battery_ah_24v' => 0.0,
                'battery_ah_48v' => 0.0,
                'battery_unit_ah' => 0,
                'series_count' => 0,
                'parallel_strings' => 0,
                'battery_units' => 0,
                'bank_nominal_wh' => 0.0,
                'estimated_bank_runtime_hours' => 0.0,
                'internal_1000va_runtime_hours' => $internal1000Runtime,
                'internal_2000va_runtime_hours' => $internal2000Runtime,
                'battery_config_label' => '—',
                'class_label_ka' => 'UPS არ არის არჩეული',
                'class_label_en' => 'No UPS selected',
                'summary_ka' => 'მიუთითეთ სასურველი ავტონომიური მუშაობის საათები (> 0), რომ UPS-ის ზუსტი კრიტერიუმები დაითვალოს.',
                'summary_en' => 'Enter desired backup runtime hours (> 0) to calculate exact UPS criteria.',
                'why_ka' => '',
                'criteria' => [],
            ];
        }

        if ($batteryWh <= 1200) {
            $busVoltage = 12;
            $seriesCount = 1;
        } elseif ($batteryWh <= 3000) {
            $busVoltage = 24;
            $seriesCount = 2;
        } else {
            $busVoltage = 48;
            $seriesCount = 4;
        }

        $requiredAhAtBus = $batteryWh / $busVoltage;
        $unitAh = null;
        $parallelStrings = 1;
        foreach (self::STANDARD_BATTERY_AH as $candidateAh) {
            if ($candidateAh >= $requiredAhAtBus) {
                $unitAh = $candidateAh;
                break;
            }
        }
        if ($unitAh === null) {
            $unitAh = 100;
            $parallelStrings = max(1, (int) ceil($requiredAhAtBus / $unitAh));
        }

        $batteryUnits = $seriesCount * $parallelStrings;
        $bankNominalWh = (float) ($busVoltage * $unitAh * $parallelStrings);
        $estimatedBankRuntime = $acWatts > 0
            ? round($bankNominalWh * $inverter * $dod / $acWatts, 2)
            : 0.0;

        if ($upsMinOutputWatts <= 480 && $batteryWh <= 108) {
            $tier = 'compact_line_interactive';
            $requiresExternal = false;
            $minTierVa = 1000;
            $classLabelKa = 'Line-Interactive UPS 1000VA / 600W (შიდა 12V 9Ah)';
            $classLabelEn = 'Line-Interactive UPS 1000VA / 600W (internal 12V 9Ah)';
            $batteryConfigLabel = 'შიდა 1 × 12V 9Ah AGM';
        } elseif ($upsMinOutputWatts <= 1050 && $batteryWh <= 216) {
            $tier = 'standard_line_interactive';
            $requiresExternal = false;
            $minTierVa = 2000;
            $classLabelKa = 'Line-Interactive UPS 2000VA / 1200W (შიდა 2×12V 9Ah)';
            $classLabelEn = 'Line-Interactive UPS 2000VA / 1200W (internal 2×12V 9Ah)';
            $batteryConfigLabel = 'შიდა 2 × 12V 9Ah AGM';
        } elseif ($upsMinOutputWatts <= 900 && $batteryWh <= 2400) {
            $tier = 'long_runtime_external_battery';
            $requiresExternal = true;
            $minTierVa = 1000;
            $classLabelKa = 'გრძელვადიანი Online UPS / Pure Sine ინვერტორი (1000VA / 700–900W) + გარე აკუმულატორი';
            $classLabelEn = 'Long-Runtime Online UPS / Pure Sine Inverter (1000VA / 700–900W) + External Battery';
            $batteryConfigLabel = "{$batteryUnits} × 12V {$unitAh}Ah AGM / LiFePO4";
        } else {
            $tier = 'online_rack_external_battery';
            $requiresExternal = true;
            $minTierVa = 2000;
            $classLabelKa = 'Online Double-Conversion UPS (2000–3000VA+) + გარე აკუმულატორების ბანკი';
            $classLabelEn = 'Online Double-Conversion UPS (2000–3000VA+) + External Battery Bank';
            $batteryConfigLabel = "{$batteryUnits} × 12V {$unitAh}Ah ({$busVoltage}V ბანკი)";
        }

        $recommendedVa = $minTierVa;
        foreach (self::STANDARD_UPS_VA as $candidateVa) {
            if ($candidateVa >= max($upsMinVa, $minTierVa)) {
                $recommendedVa = $candidateVa;
                break;
            }
        }
        if ($upsMinVa > max(self::STANDARD_UPS_VA)) {
            $recommendedVa = $upsMinVa;
        }
        $recommendedUpsWatts = (int) ceil($recommendedVa * $powerFactor);

        $internalMinutes = (int) round($internal1000Runtime * 60);
        $acRounded = round($acWatts, 1);
        $whyKa = $requiresExternal
            ? "ჩვეულებრივი 1000VA/600W (12V 9Ah) UPS {$acRounded}W დატვირთვაზე გაძლებს მხოლოდ ~{$internalMinutes} წუთს ({$internal1000Runtime} სთ). {$runtime} საათიანი უწყვეტი მუშაობისთვის აუცილებელია გარე აკუმულატორიანი სისტემა ({$batteryConfigLabel}, რეალური ავტონომია ~{$estimatedBankRuntime} სთ)."
            : "სტანდარტული შიდა-აკუმულატორიანი UPS ({$recommendedVa}VA / {$recommendedUpsWatts}W) სრულად აკმაყოფილებს {$runtime} საათის მოთხოვნას.";

        $summaryKa = "{$classLabelKa} · კონფიგურაცია: {$batteryConfigLabel} (დატვირთვა: {$acRounded} W, მინ. {$upsMinVa} VA, ენერგია: ".round($batteryWh, 1).' Wh)';
        $summaryEn = "{$classLabelEn} · Battery: {$batteryUnits} × 12V {$unitAh}Ah at {$busVoltage}V (Load: {$acRounded} W, min {$upsMinVa} VA, ".round($batteryWh, 1).' Wh)';

        return [
            'tier' => $tier,
            'requires_external_battery' => $requiresExternal,
            'recommended_ups_va' => $recommendedVa,
            'recommended_ups_watts' => $recommendedUpsWatts,
            'recommended_bus_voltage' => $busVoltage,
            'battery_ah_12v' => $ah12v,
            'battery_ah_24v' => $ah24v,
            'battery_ah_48v' => $ah48v,
            'battery_unit_ah' => $unitAh,
            'series_count' => $seriesCount,
            'parallel_strings' => $parallelStrings,
            'battery_units' => $batteryUnits,
            'bank_nominal_wh' => round($bankNominalWh, 1),
            'estimated_bank_runtime_hours' => $estimatedBankRuntime,
            'internal_1000va_runtime_hours' => $internal1000Runtime,
            'internal_2000va_runtime_hours' => $internal2000Runtime,
            'battery_config_label' => $batteryConfigLabel,
            'class_label_ka' => $classLabelKa,
            'class_label_en' => $classLabelEn,
            'summary_ka' => $summaryKa,
            'summary_en' => $summaryEn,
            'why_ka' => $whyKa,
            'criteria' => [
                'ac_load_watts' => round($acWatts, 1),
                'min_output_watts' => round($upsMinOutputWatts, 1),
                'min_va' => $upsMinVa,
                'recommended_va' => $recommendedVa,
                'battery_nominal_wh' => round($batteryWh, 1),
                'battery_ah_12v' => $ah12v,
                'battery_ah_24v' => $ah24v,
                'battery_ah_48v' => $ah48v,
                'pure_sine_wave_required' => $requiresExternal,
            ],
        ];
    }

    private function bounded(mixed $value, float $min, float $max): float
    {
        return min($max, max($min, is_numeric($value) ? (float) $value : $min));
    }

    private function suggestedSingleDisk(float $requiredTb): ?int
    {
        foreach (self::STANDARD_DISK_SIZES_TB as $size) {
            if ($size >= $requiredTb) {
                return $size;
            }
        }

        return null;
    }

    /**
     * Prefer the current MP input while retaining compatibility with payloads
     * created before the engineering calculator moved away from width × height.
     */
    private function megapixels(array $group): float
    {
        if (array_key_exists('megapixels', $group) && is_numeric($group['megapixels'])) {
            $megapixels = $this->bounded($group['megapixels'], 2, 64);

            return round($megapixels / 2) * 2;
        }

        $width = $this->bounded($group['width'] ?? 2560, 320, 16384);
        $height = $this->bounded($group['height'] ?? 1440, 240, 8640);

        return $width * $height / 1000000;
    }
}
