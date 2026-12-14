<?php

namespace App\Support\Calculators;

use App\Models\QuoteCatalogItem;
use App\Models\Service;

/**
 * Evaluates real-time CCTV camera ↔ recorder ↔ storage ↔ PoE/PSU ↔ UPS
 * compatibility against the active catalog and attaches admin-only NeoTech
 * & Intellcom supplier links.
 *
 * SECURITY: Supplier links returned here are strictly for authenticated
 * Filament admin pages. Never expose this output on public endpoints.
 */
final class CctvCompatibilityService
{
    /**
     * @param  array<string, mixed>  $engineeringResult
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function evaluate(array $engineeringResult, array $context = []): array
    {
        $systemType = in_array($context['system_type'] ?? '', ['ip', 'analog'], true)
            ? (string) $context['system_type']
            : ((string) ($engineeringResult['system_type'] ?? 'ip') === 'analog' ? 'analog' : 'ip');

        $storagePlan = is_array($engineeringResult['storage_plan'] ?? null)
            ? $engineeringResult['storage_plan']
            : [];
        $upsRec = is_array($engineeringResult['ups_recommendation'] ?? null)
            ? $engineeringResult['ups_recommendation']
            : [];

        $raid = in_array($context['raid'] ?? '', ['none', 'raid1', 'raid5'], true)
            ? (string) $context['raid']
            : ((string) ($storagePlan['raid'] ?? 'none'));
        $codec = in_array($context['codec'] ?? '', ['h264', 'h265', 'h265plus'], true)
            ? (string) $context['codec']
            : 'h265';

        $cameraCount = max(0, (int) ($engineeringResult['camera_count'] ?? 0));
        $videoPeakMbps = (float) ($engineeringResult['video_peak_mbps'] ?? 0);
        $storageRequiredTb = (float) ($engineeringResult['storage_required_tb'] ?? 0);
        $poeLoadWatts = (float) ($engineeringResult['poe_load_watts'] ?? 0);
        $poeBudgetWatts = (float) ($engineeringResult['poe_budget_watts'] ?? 0);
        $acLoadWatts = (float) ($engineeringResult['ac_load_watts'] ?? 0);
        $upsMinOutputWatts = (float) ($engineeringResult['ups_min_output_watts'] ?? 0);
        $upsMinVa = (int) ($engineeringResult['ups_min_va'] ?? 0);
        $batteryNominalWh = (float) ($engineeringResult['battery_nominal_wh'] ?? 0);
        $runtimeHours = (float) ($engineeringResult['runtime_hours'] ?? 0);

        $maxCameraMp = is_numeric($context['max_camera_mp'] ?? null)
            ? (float) $context['max_camera_mp']
            : (float) collect($engineeringResult['groups'] ?? [])->max('megapixels');
        if ($maxCameraMp <= 0) {
            $maxCameraMp = 4.0;
        }

        $serviceId = Service::query()
            ->where('slug', 'security-camera-installation')
            ->value('id');

        $catalogItems = $serviceId
            ? QuoteCatalogItem::query()
                ->where('service_id', $serviceId)
                ->where('is_active', true)
                ->with(['supplierRelation', 'supplierOffers.supplier'])
                ->orderBy('component_key')
                ->get()
            : collect();

        // -----------------------------------------------------------------
        // 1. Strict NVR (IP) vs DVR (Analog) Recorder Filtering
        // -----------------------------------------------------------------
        $compatibleRecorders = [];
        $excludedRecorders = [];

        foreach ($catalogItems->where('category', 'recorder') as $item) {
            $evaluation = $this->evaluateRecorder(
                item: $item,
                systemType: $systemType,
                cameraCount: $cameraCount,
                maxCameraMp: $maxCameraMp,
                videoPeakMbps: $videoPeakMbps,
                storageRequiredTb: $storageRequiredTb,
                raid: $raid,
                codec: $codec,
            );

            if ($evaluation['compatible']) {
                $compatibleRecorders[] = $evaluation;
            } else {
                $excludedRecorders[] = $evaluation;
            }
        }

        usort($compatibleRecorders, function (array $a, array $b): int {
            $capCmp = ($a['total_channels'] <=> $b['total_channels']);
            if ($capCmp !== 0) {
                return $capCmp;
            }
            $bayCmp = ($a['total_sata_bays'] <=> $b['total_sata_bays']);
            if ($bayCmp !== 0) {
                return $bayCmp;
            }

            return $a['units_needed'] <=> $b['units_needed'];
        });

        if ($compatibleRecorders !== []) {
            $compatibleRecorders[0]['is_optimal'] = true;
        }

        $selectedRecorderKey = trim((string) ($context['selected_recorder_key'] ?? ''));
        $optimalRecorder = collect($compatibleRecorders)->firstWhere('component_key', $selectedRecorderKey)
            ?? ($compatibleRecorders[0] ?? null);

        // -----------------------------------------------------------------
        // 2. Strict IP vs Analog Camera Filtering (matched to active recorder)
        // -----------------------------------------------------------------
        $recorderMaxMp = is_numeric($optimalRecorder['max_resolution_mp'] ?? null)
            ? (float) $optimalRecorder['max_resolution_mp']
            : 12.0;

        $compatibleCameras = [];
        $excludedCameras = [];

        foreach ($catalogItems->where('category', 'camera') as $item) {
            $specs = is_array($item->technical_specs) ? $item->technical_specs : [];
            $camSignal = strtolower(trim((string) ($specs['signal_type'] ?? (str_starts_with($item->component_key, 'analog-') ? 'analog' : 'ip'))));
            $camMp = is_numeric($specs['max_resolution_mp'] ?? null) ? (float) $specs['max_resolution_mp'] : 4.0;
            $reasons = [];

            if ($camSignal !== $systemType) {
                $reasons[] = $systemType === 'ip'
                    ? 'ანალოგური კამერა შეუთავსებელია IP / NVR სისტემასთან'
                    : 'IP კამერა შეუთავსებელია ანალოგურ DVR სისტემასთან';
            }

            if ($optimalRecorder !== null && $camMp > $recorderMaxMp) {
                $reasons[] = "{$camMp} MP აღემატება ჩამწერის მაქსიმუმს ({$recorderMaxMp} MP)";
            }

            $entry = $this->formatItemEntry($item, [
                'signal_type' => $camSignal,
                'max_resolution_mp' => $camMp,
                'power_watts' => $specs['power_watts'] ?? null,
                'compatible' => $reasons === [],
                'reasons' => $reasons,
            ]);

            if ($reasons === []) {
                $compatibleCameras[] = $entry;
            } else {
                $excludedCameras[] = $entry;
            }
        }

        // -----------------------------------------------------------------
        // 3. Network PoE Switches (IP only) vs 12V DC PSU (Analog only)
        // -----------------------------------------------------------------
        $compatiblePowerNetwork = [];
        if ($systemType === 'ip') {
            foreach ($catalogItems->where('category', 'network') as $item) {
                $specs = is_array($item->technical_specs) ? $item->technical_specs : [];
                $signal = strtolower(trim((string) ($specs['signal_type'] ?? 'ip')));
                if ($signal !== 'ip') {
                    continue;
                }
                $ports = (int) ($specs['poe_ports'] ?? 0);
                if ($ports <= 0) {
                    continue;
                }
                $switchBudget = (float) ($specs['poe_budget_watts'] ?? 0);
                $isScalable24 = $item->component_key === 'poe-switch-24';
                $units = $isScalable24 ? max(1, (int) ceil(max(1, $cameraCount) / $ports)) : 1;

                if ($ports * $units < max(1, $cameraCount)) {
                    continue;
                }
                if ($switchBudget > 0 && ($switchBudget * $units) < $poeLoadWatts) {
                    continue;
                }

                $compatiblePowerNetwork[] = $this->formatItemEntry($item, [
                    'units_needed' => $units,
                    'poe_ports' => $ports * $units,
                    'poe_budget_watts' => round($switchBudget * $units, 1),
                    'compatible' => true,
                    'is_optimal' => false,
                ]);
            }

            usort($compatiblePowerNetwork, fn (array $a, array $b): int => ($a['poe_ports'] <=> $b['poe_ports']));
            if ($compatiblePowerNetwork !== []) {
                $compatiblePowerNetwork[0]['is_optimal'] = true;
            }
        } else {
            foreach ($catalogItems->where('component_key', 'analog-psu-12v') as $item) {
                $units = max(1, (int) ceil(max(1, $cameraCount) / 8));
                $compatiblePowerNetwork[] = $this->formatItemEntry($item, [
                    'units_needed' => $units,
                    'compatible' => true,
                    'is_optimal' => true,
                ]);
            }
        }

        // -----------------------------------------------------------------
        // 4. Surveillance HDD Storage
        // -----------------------------------------------------------------
        $compatibleStorage = [];
        foreach ($catalogItems->where('category', 'storage') as $item) {
            $compatibleStorage[] = $this->formatItemEntry($item, [
                'recommended_disk_tb' => $storagePlan['recommended_disk_tb'] ?? 8,
                'units_needed' => max(1, (int) ($storagePlan['disks_8tb_equivalent'] ?? 1)),
                'recommended_plan_units' => max(1, (int) ($storagePlan['disk_count'] ?? 1)),
                'compatible' => true,
            ]);
        }

        // -----------------------------------------------------------------
        // 5. UPS & External Battery Recommendations
        // -----------------------------------------------------------------
        $compatibleUps = [];
        $excludedUps = [];
        $requiresExternal = (bool) ($upsRec['requires_external_battery'] ?? false);
        $tier = (string) ($upsRec['tier'] ?? 'none');
        $inverterEff = 0.85;
        $dod = 0.80;

        foreach ($catalogItems->filter(fn (QuoteCatalogItem $item): bool => str_starts_with($item->component_key, 'ups-')) as $item) {
            $specs = is_array($item->technical_specs) ? $item->technical_specs : [];
            $supportsExt = (bool) ($specs['supports_external_battery'] ?? false);
            $upsWatts = (float) ($specs['ups_watts'] ?? 0);
            $upsVa = (int) ($specs['ups_va'] ?? 0);
            $batteryWh = (float) ($specs['battery_wh'] ?? 0);
            $reasons = [];

            if ($tier === 'none' || $runtimeHours <= 0 || $cameraCount <= 0) {
                $reasons[] = 'UPS ავტონომიური მუშაობა არ არის მოთხოვნილი (0 სთ)';
            } elseif ($item->component_key === 'ups-external-battery') {
                if (! $requiresExternal) {
                    $reasons[] = 'მოკლე ავტონომიისთვის გარე აკუმულატორი საჭირო არ არის';
                }
            } elseif ($requiresExternal) {
                if (! $supportsExt) {
                    $estHours = $acLoadWatts > 0 && $batteryWh > 0
                        ? round($batteryWh * $inverterEff * $dod / $acLoadWatts, 2)
                        : 0.0;
                    $reasons[] = "შიდა აკუმულატორი გაძლებს მხოლოდ ~{$estHours} სთ (მოთხოვნილია {$runtimeHours} სთ) — აუცილებელია გარე აკუმულატორიანი სისტემა";
                }
            } else {
                if ($supportsExt) {
                    $reasons[] = 'მოკლე ავტონომიისთვის ოპტიმალურია კომპაქტური Line-Interactive UPS';
                } elseif ($upsWatts > 0 && $upsWatts < $upsMinOutputWatts) {
                    $reasons[] = "გამომავალი სიმძლავრე ({$upsWatts}W) ნაკლებია საჭიროზე ({$upsMinOutputWatts}W)";
                } elseif ($acLoadWatts > 0 && $batteryWh > 0) {
                    $estHours = round($batteryWh * $inverterEff * $dod / $acLoadWatts, 2);
                    if ($estHours + 0.05 < $runtimeHours) {
                        $reasons[] = "შიდა ბატარეა გაძლებს ~{$estHours} სთ (მოთხოვნილია {$runtimeHours} სთ)";
                    }
                }
            }

            $units = $item->component_key === 'ups-external-battery'
                ? max(1, (int) ($upsRec['battery_units'] ?? 1))
                : 1;

            $entry = $this->formatItemEntry($item, [
                'ups_va' => $upsVa,
                'ups_watts' => $upsWatts,
                'battery_wh' => $batteryWh,
                'supports_external_battery' => $supportsExt,
                'units_needed' => $units,
                'compatible' => $reasons === [],
                'reasons' => $reasons,
            ]);

            if ($reasons === []) {
                $compatibleUps[] = $entry;
            } else {
                $excludedUps[] = $entry;
            }
        }

        // -----------------------------------------------------------------
        // 6. Structured 7-Check Compatibility Test Matrix
        // -----------------------------------------------------------------
        $tests = $this->buildTests(
            systemType: $systemType,
            cameraCount: $cameraCount,
            maxCameraMp: $maxCameraMp,
            codec: $codec,
            raid: $raid,
            videoPeakMbps: $videoPeakMbps,
            storageRequiredTb: $storageRequiredTb,
            poeLoadWatts: $poeLoadWatts,
            poeBudgetWatts: $poeBudgetWatts,
            acLoadWatts: $acLoadWatts,
            upsMinOutputWatts: $upsMinOutputWatts,
            upsMinVa: $upsMinVa,
            runtimeHours: $runtimeHours,
            upsRec: $upsRec,
            storagePlan: $storagePlan,
            optimalRecorder: $optimalRecorder,
            compatibleCameras: $compatibleCameras,
            compatiblePowerNetwork: $compatiblePowerNetwork,
            compatibleUps: $compatibleUps,
        );

        return [
            'system_type' => $systemType,
            'all_passed' => ! collect($tests)->contains(fn (array $test): bool => $test['status'] === 'FAIL'),
            'tests' => $tests,
            'optimal_recorder' => $optimalRecorder,
            'compatible_cameras' => $compatibleCameras,
            'excluded_cameras' => $excludedCameras,
            'compatible_recorders' => $compatibleRecorders,
            'excluded_recorders' => $excludedRecorders,
            'compatible_power_network' => $compatiblePowerNetwork,
            'compatible_storage' => $compatibleStorage,
            'compatible_ups' => $compatibleUps,
            'excluded_ups' => $excludedUps,
        ];
    }

    /** @return array<string, mixed> */
    private function evaluateRecorder(
        QuoteCatalogItem $item,
        string $systemType,
        int $cameraCount,
        float $maxCameraMp,
        float $videoPeakMbps,
        float $storageRequiredTb,
        string $raid,
        string $codec,
    ): array {
        $specs = is_array($item->technical_specs) ? $item->technical_specs : [];
        $signal = strtolower(trim((string) ($specs['signal_type'] ?? (str_starts_with($item->component_key, 'dvr') ? 'analog' : 'ip'))));
        $recorderType = strtolower(trim((string) ($specs['recorder_type'] ?? ($signal === 'analog' ? 'dvr' : 'nvr'))));
        $channels = max(1, (int) ($specs['channels'] ?? 0));
        $incomingMbps = (float) ($specs['incoming_bandwidth_mbps'] ?? 0);
        $maxMp = (float) ($specs['max_resolution_mp'] ?? 8);
        $sataBays = (int) ($specs['sata_bays'] ?? 1);
        $maxHddTb = (float) ($specs['max_hdd_tb'] ?? 8);
        $raidLevels = collect($specs['raid_levels'] ?? ['none'])->map(fn ($v) => strtolower((string) $v))->all();
        $codecs = collect($specs['codecs'] ?? ['h264', 'h265', 'h265plus'])->map(fn ($v) => strtolower((string) $v))->all();

        $isScalableTopTier = in_array($item->component_key, ['nvr-64ch-320mbps', 'dvr-32ch'], true);
        $unitsNeeded = ($isScalableTopTier && $cameraCount > $channels)
            ? max(1, (int) ceil($cameraCount / $channels))
            : 1;

        $reasons = [];

        if ($signal !== $systemType) {
            $reasons[] = $systemType === 'ip'
                ? 'DVR/ანალოგური ჩამწერი შეუთავსებელია IP კამერებთან'
                : 'NVR (IP) ჩამწერი შეუთავსებელია ანალოგურ კამერებთან';
        }

        $totalChannels = $channels * $unitsNeeded;
        if ($cameraCount > 0 && $totalChannels < $cameraCount) {
            $reasons[] = "მხოლოდ {$channels} არხი — არასაკმარისია {$cameraCount} კამერისთვის";
        }

        if ($maxMp > 0 && $maxCameraMp > $maxMp) {
            $reasons[] = "მაქს. {$maxMp} MP — კამერა არის {$maxCameraMp} MP";
        }

        if ($codecs !== [] && ! in_array($codec, $codecs, true)) {
            $reasons[] = 'არ აქვს '.strtoupper($codec).' კოდეკის მხარდაჭერა';
        }

        $totalBandwidth = $incomingMbps * $unitsNeeded;
        if ($incomingMbps > 0 && $videoPeakMbps > $totalBandwidth) {
            $reasons[] = "ბიტრეიტი {$videoPeakMbps} Mbps აღემატება {$totalBandwidth} Mbps ლიმიტს";
        }

        if ($raidLevels !== [] && ! in_array($raid, $raidLevels, true)) {
            $reasons[] = strtoupper($raid).' არ არის მხარდაჭერილი ამ მოდელზე';
        }

        $totalSataBays = $sataBays * $unitsNeeded;
        $minRaidBays = match ($raid) {
            'raid5' => 3,
            'raid1' => 2,
            default => 1,
        };
        if ($totalSataBays < $minRaidBays) {
            $reasons[] = "მხოლოდ {$totalSataBays} SATA bay — ".strtoupper($raid)."-ს სჭირდება ≥{$minRaidBays} დისკი";
        } elseif ($storageRequiredTb > 0 && $maxHddTb > 0) {
            $usableCapacity = match ($raid) {
                'raid1' => floor($totalSataBays / 2) * $maxHddTb,
                'raid5' => max(0, $totalSataBays - 1) * $maxHddTb,
                default => $totalSataBays * $maxHddTb,
            };
            if ($usableCapacity < $storageRequiredTb) {
                $reasons[] = "მაქს. სასარგებლო არქივი {$usableCapacity} TB ნაკლებია საჭიროზე ({$storageRequiredTb} TB)";
            }
        }

        return $this->formatItemEntry($item, [
            'signal_type' => $signal,
            'recorder_type' => $recorderType,
            'channels' => $channels,
            'total_channels' => $totalChannels,
            'incoming_bandwidth_mbps' => $incomingMbps,
            'max_resolution_mp' => $maxMp,
            'sata_bays' => $sataBays,
            'total_sata_bays' => $totalSataBays,
            'max_hdd_tb' => $maxHddTb,
            'raid_levels' => $raidLevels,
            'units_needed' => $unitsNeeded,
            'is_optimal' => false,
            'compatible' => $reasons === [],
            'reasons' => $reasons,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function formatItemEntry(QuoteCatalogItem $item, array $extra = []): array
    {
        $salePrice = ($item->purchase_price !== null || $item->sale_price !== null)
            ? $item->effectiveSalePrice()
            : null;

        return array_merge([
            'id' => $item->getKey(),
            'component_key' => $item->component_key,
            'name' => $item->name,
            'category' => $item->category,
            'brand' => $item->brand,
            'model' => $item->model,
            'sale_price' => $salePrice,
            'supplier' => $item->supplierRelation?->name ?? $item->supplier,
            'supplier_url' => $item->supplier_url,
            'supplier_links' => CctvSupplierDirectory::linksForCatalogItem($item, $item->component_key),
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $upsRec
     * @param  array<string, mixed>  $storagePlan
     * @param  array<string, mixed>|null  $optimalRecorder
     * @param  array<int, array<string, mixed>>  $compatibleCameras
     * @param  array<int, array<string, mixed>>  $compatiblePowerNetwork
     * @param  array<int, array<string, mixed>>  $compatibleUps
     * @return array<int, array<string, string>>
     */
    private function buildTests(
        string $systemType,
        int $cameraCount,
        float $maxCameraMp,
        string $codec,
        string $raid,
        float $videoPeakMbps,
        float $storageRequiredTb,
        float $poeLoadWatts,
        float $poeBudgetWatts,
        float $acLoadWatts,
        float $upsMinOutputWatts,
        int $upsMinVa,
        float $runtimeHours,
        array $upsRec,
        array $storagePlan,
        ?array $optimalRecorder,
        array $compatibleCameras,
        array $compatiblePowerNetwork,
        array $compatibleUps,
    ): array {
        if ($cameraCount <= 0) {
            return [[
                'key' => 'camera_count',
                'name' => 'კამერების რაოდენობა',
                'status' => 'FAIL',
                'detail' => 'დაამატეთ მინიმუმ 1 კამერა თავსებადობის შესამოწმებლად.',
            ]];
        }

        $recorderLabel = $optimalRecorder
            ? trim(($optimalRecorder['brand'] ?? '').' '.($optimalRecorder['model'] ?? $optimalRecorder['name'])).' ('.$optimalRecorder['units_needed'].'× '.$optimalRecorder['channels'].'ch)'
            : 'თავსებადი ჩამწერი ვერ მოიძებნა';

        $tests = [];

        // 1. IP↔NVR vs Analog↔DVR Protocol Match
        $expectedRecorderType = $systemType === 'ip' ? 'NVR' : 'DVR / XVR';
        $techPass = $compatibleCameras !== [] && $optimalRecorder !== null && ($optimalRecorder['signal_type'] ?? '') === $systemType;
        $tests[] = [
            'key' => 'technology_protocol',
            'name' => 'ტექნოლოგიის თავსებადობა ('.($systemType === 'ip' ? 'IP ↔ NVR' : 'Analog ↔ DVR').')',
            'status' => $techPass ? 'PASS' : 'FAIL',
            'detail' => $techPass
                ? count($compatibleCameras).' თავსებადი '.($systemType === 'ip' ? 'IP' : 'ანალოგური')." კამერა ↔ {$expectedRecorderType} ({$recorderLabel})"
                : "არჩეული პარამეტრებისთვის თავსებადი {$expectedRecorderType} ან კამერები ვერ მოიძებნა.",
        ];

        // 2. Channel Count Capacity
        $totalCh = (int) ($optimalRecorder['total_channels'] ?? 0);
        $chPass = $optimalRecorder !== null && $totalCh >= $cameraCount;
        $tests[] = [
            'key' => 'channel_capacity',
            'name' => 'არხების ტევადობა',
            'status' => $chPass ? 'PASS' : 'FAIL',
            'detail' => $chPass
                ? "{$cameraCount} კამერა ≤ {$totalCh} არხი ({$recorderLabel})"
                : "{$cameraCount} კამერისთვის საჭირო არხები ვერ დაკმაყოფილდა.",
        ];

        // 3. Resolution & Codec
        $recMaxMp = (float) ($optimalRecorder['max_resolution_mp'] ?? 0);
        $mpCodecPass = $optimalRecorder !== null && $recMaxMp >= $maxCameraMp;
        $tests[] = [
            'key' => 'resolution_and_codec',
            'name' => 'გარჩევადობა (MP) და კოდეკი',
            'status' => $mpCodecPass ? 'PASS' : 'FAIL',
            'detail' => $mpCodecPass
                ? "{$maxCameraMp} MP / ".strtoupper($codec)." ≤ ჩამწერის მაქს. {$recMaxMp} MP"
                : "ჩამწერის ლიმიტი ვერ ფარავს {$maxCameraMp} MP / ".strtoupper($codec).'-ს.',
        ];

        // 4. Bandwidth
        $recBw = (float) ($optimalRecorder['incoming_bandwidth_mbps'] ?? 0) * max(1, (int) ($optimalRecorder['units_needed'] ?? 1));
        $bwPass = $optimalRecorder !== null && ($recBw <= 0 || $videoPeakMbps <= $recBw);
        $tests[] = [
            'key' => 'bandwidth_capacity',
            'name' => 'ქსელის გამტარუნარიანობა (Bandwidth)',
            'status' => $bwPass ? 'PASS' : 'FAIL',
            'detail' => $bwPass
                ? "{$videoPeakMbps} Mbps პიკური ნაკადი ≤ {$recBw} Mbps Incoming"
                : "{$videoPeakMbps} Mbps აღემატება {$recBw} Mbps-ს.",
        ];

        // 5. Storage Bays & RAID
        $bays = (int) ($optimalRecorder['total_sata_bays'] ?? 0);
        $neededBays = (int) ($storagePlan['min_sata_bays'] ?? 1);
        $storageLabel = (string) ($storagePlan['label_ka'] ?? "{$storageRequiredTb} TB");
        $storagePass = $optimalRecorder !== null && $bays > 0;
        $tests[] = [
            'key' => 'storage_bays_and_raid',
            'name' => 'HDD მოცულობა, SATA Bay და '.strtoupper($raid),
            'status' => $storagePass ? 'PASS' : 'FAIL',
            'detail' => $storagePass
                ? "საჭირო {$storageRequiredTb} TB ({$storageLabel}) · ჩამწერს აქვს {$bays} SATA bay"
                : "საჭირო {$storageRequiredTb} TB / ".strtoupper($raid)." (≥{$neededBays} bay) თავსებადი ჩამწერი ვერ მოიძებნა.",
        ];

        // 6. PoE / 12V DC Power Delivery
        $firstNet = $compatiblePowerNetwork[0] ?? null;
        $powerPass = $firstNet !== null;
        if ($systemType === 'ip') {
            $ports = (int) ($firstNet['poe_ports'] ?? 0);
            $budget = (float) ($firstNet['poe_budget_watts'] ?? 0);
            $tests[] = [
                'key' => 'power_delivery',
                'name' => 'PoE პორტები და ენერგობიუჯეტი',
                'status' => $powerPass ? 'PASS' : 'WARN',
                'detail' => $powerPass
                    ? "{$cameraCount} კამერა ({$poeLoadWatts} W; რეზერვით {$poeBudgetWatts} W) ≤ {$ports} PoE პორტი / {$budget} W"
                    : "გაფართოებული PoE ბიუჯეტის ({$poeBudgetWatts} W) სვიჩი შესარჩევია ხელით.",
            ];
        } else {
            $psuUnits = (int) ($firstNet['units_needed'] ?? max(1, (int) ceil($cameraCount / 8)));
            $tests[] = [
                'key' => 'power_delivery',
                'name' => '12V DC კვების ბლოკი (Analog)',
                'status' => $powerPass ? 'PASS' : 'WARN',
                'detail' => "{$psuUnits} × 8-არხიანი 12V 10A ბლოკი (PoE სვიჩი საჭირო არ არის).",
            ];
        }

        // 7. UPS Capacity & Multi-hour Autonomy
        if ($runtimeHours <= 0 || ($upsRec['tier'] ?? 'none') === 'none') {
            $tests[] = [
                'key' => 'ups_autonomy',
                'name' => 'UPS ავტონომიური კვება',
                'status' => 'WARN',
                'detail' => "AC დატვირთვა {$acLoadWatts} W ({$upsMinVa} VA). ავტონომია მითითებულია 0 სთ.",
            ];
        } else {
            $upsPass = $compatibleUps !== [];
            $estHours = (float) ($upsRec['estimated_bank_runtime_hours'] ?? 0);
            $batteryCfg = (string) ($upsRec['battery_config_label'] ?? '');
            $tests[] = [
                'key' => 'ups_autonomy',
                'name' => "UPS კრიტერიუმი ({$runtimeHours} სთ ავტონომია)",
                'status' => $upsPass ? 'PASS' : 'FAIL',
                'detail' => ($upsRec['requires_external_battery'] ?? false)
                    ? "{$acLoadWatts} W / მინ. {$upsMinOutputWatts} W ({$upsMinVa} VA) · საჭიროა გარე ბატარეა {$batteryCfg} (~{$estHours} სთ)"
                    : "{$acLoadWatts} W / მინ. {$upsMinVa} VA · {$batteryCfg} (შიდა UPS ყოფნის {$runtimeHours} სთ-ს)",
            ];
        }

        return $tests;
    }
}
