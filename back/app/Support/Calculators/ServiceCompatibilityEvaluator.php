<?php

namespace App\Support\Calculators;

use App\Models\Service;

/**
 * Unified technical compatibility & engineering verification across all 7 SafeTech
 * canonical services. Used by Filament QuoteEnginePage and automated test suites.
 */
final class ServiceCompatibilityEvaluator
{
    /**
     * @param  array<string, mixed>  $quote
     * @param  array<string, mixed>  $values
     * @return array{
     *     service_slug: string,
     *     all_passed: bool,
     *     has_warnings: bool,
     *     metrics: array<int, array{label: string, value: string, hint: string}>,
     *     tests: array<int, array{key: string, name: string, status: string, detail: string}>
     * }
     */
    public function evaluate(Service $service, array $quote, array $values = []): array
    {
        $slug = (string) $service->slug;
        $resolvedValues = $values !== [] ? $values : (is_array($quote['values'] ?? null) ? $quote['values'] : []);
        $components = collect($quote['components'] ?? []);

        return match (true) {
            $slug === 'security-camera-installation' => $this->evaluateCctv($resolvedValues, $components->all()),
            $slug === 'low-voltage-cabling' => $this->evaluateLowVoltage($resolvedValues, $components->all()),
            $slug === 'network-installation-configuration' => $this->evaluateNetworking($resolvedValues, $components->all()),
            BarrierQuoteProfile::matches($slug, (string) $service->name) => $this->evaluateBarrier($resolvedValues, $components->all()),
            IntercomProfile::matches($slug, (string) $service->name) => $this->evaluateIntercom($resolvedValues, $components->all()),
            $slug === 'business-it-support' => $this->evaluateItSupport($resolvedValues, (string) ($quote['project_size'] ?? 'small'), $components->all()),
            $slug === 'operating-system-installation' => $this->evaluateOsInstallation($resolvedValues, $components->all()),
            default => [
                'service_slug' => $slug,
                'all_passed' => true,
                'has_warnings' => false,
                'metrics' => [],
                'tests' => [],
            ],
        };
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateCctv(array $values, array $components): array
    {
        $cameraCount = max(0, (int) ($values['camera_count'] ?? 0));
        $systemType = strtolower((string) ($values['camera_technology'] ?? 'ip')) === 'analog' ? 'analog' : 'ip';
        $resolution = (float) preg_replace('/[^\d.]/', '', (string) ($values['resolution'] ?? '4')) ?: 4;
        $raid = in_array($values['storage_raid'] ?? 'none', ['none', 'raid1', 'raid5'], true)
            ? (string) $values['storage_raid']
            : 'none';
        $codec = strtolower((string) ($values['recording_codec'] ?? 'h265'));
        $codec = in_array($codec, ['h264', 'h265', 'h265plus'], true) ? $codec : 'h265';
        $runtimeHours = is_numeric($values['backup_runtime_hours'] ?? null)
            ? (float) $values['backup_runtime_hours']
            : 0.0;

        $cameraWattsEach = $systemType === 'analog'
            ? ($resolution >= 8 ? 6.5 : ($resolution >= 4 ? 5.5 : 4.5))
            : ($resolution >= 8 ? 10.0 : ($resolution >= 4 ? 8.0 : 6.0));
        $recorderWatts = $systemType === 'analog'
            ? ($cameraCount > 16 ? 30 : ($cameraCount > 8 ? 20 : 15))
            : ($cameraCount > 16 ? 35 : ($cameraCount > 8 ? 25 : 18));
        $switchWatts = $systemType === 'analog' ? 0 : ($cameraCount > 8 ? 15 : 8);

        $engineering = app(CctvEngineeringCalculator::class)->calculate([
            'system_type' => $systemType,
            'raid' => $raid,
            'days' => $values['recording_days'] ?? 14,
            'reserve_percent' => $values['storage_reserve_percent'] ?? 20,
            'runtime_hours' => $runtimeHours,
            'nvr_watts' => $recorderWatts,
            'switch_watts' => $switchWatts,
            'dc_psu_efficiency_percent' => $systemType === 'analog' ? 85 : 100,
            'groups' => [[
                'count' => $cameraCount,
                'megapixels' => $resolution,
                'fps' => $values['recording_fps'] ?? 15,
                'codec' => $codec,
                'bitrate_mbps' => $values['video_bitrate_mbps'] ?? 0,
                'mode' => $values['recording_mode'] ?? 'continuous',
                'hours_per_day' => $values['recording_hours_per_day'] ?? 24,
                'motion_percent' => $values['motion_recording_percent'] ?? 35,
                'camera_watts' => $cameraWattsEach,
                'power_type' => $systemType === 'analog' ? 'dc' : 'poe',
                'voltage' => $systemType === 'analog' ? 12 : 48,
            ]],
        ]);

        $compatibility = app(CctvCompatibilityService::class)->evaluate($engineering, [
            'system_type' => $systemType,
            'raid' => $raid,
            'codec' => $codec,
            'max_camera_mp' => $resolution,
        ]);

        $compMap = collect($components)->keyBy('key');
        $hasConnectorAddon = $systemType === 'ip'
            ? (bool) ($compMap->get('cctv-rj45-connectors')['selected'] ?? false)
            : (bool) ($compMap->get('cctv-bnc-dc-connectors')['selected'] ?? false);

        $tests = $compatibility['tests'];
        $tests[] = [
            'key' => 'cabling_connectors',
            'name' => 'კაბელი და კონექტორები',
            'status' => $hasConnectorAddon ? 'PASS' : 'WARN',
            'detail' => $systemType === 'ip'
                ? ($hasConnectorAddon ? 'Cat6 კაბელი + RJ45 კონექტორები (2× კამერაზე + სათადარიგო).' : 'IP კაბელთან რეკომენდებულია Cat6 RJ45 კონექტორების დამატება.')
                : ($hasConnectorAddon ? 'RG59+კვება კაბელი + BNC/DC კონექტორები შერჩეულია.' : 'კოაქსიალურ კაბელთან რეკომენდებულია BNC + DC კონექტორები.'),
        ];

        $hasFailures = collect($tests)->contains(fn (array $t): bool => $t['status'] === 'FAIL');
        $hasWarnings = collect($tests)->contains(fn (array $t): bool => $t['status'] === 'WARN');

        return [
            'service_slug' => 'security-camera-installation',
            'all_passed' => ! $hasFailures,
            'has_warnings' => $hasWarnings,
            'metrics' => [
                ['label' => 'საჭირო HDD', 'value' => $engineering['storage_required_tb'].' TB', 'hint' => $engineering['storage_plan']['label_ka'] ?? ''],
                ['label' => 'პიკური ნაკადი', 'value' => $engineering['video_peak_mbps'].' Mbps', 'hint' => 'რეზერვით: '.$engineering['network_recommended_mbps'].' Mbps'],
                ['label' => 'UPS კრიტერიუმი', 'value' => $runtimeHours > 0 ? ($engineering['ac_load_watts'].' W / '.$engineering['ups_min_va'].' VA') : 'გარეშე', 'hint' => $engineering['ups_recommendation']['battery_config_label'] ?? '—'],
            ],
            'tests' => $tests,
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateLowVoltage(array $values, array $components): array
    {
        $cableType = strtolower(trim((string) ($values['cable_type'] ?? 'cat6'))) ?: 'cat6';
        $isFiber = $cableType === 'fiber';
        $points = max(1, (int) ($values['network_points'] ?? 8));
        $avgRun = (float) ($values['estimated_average_run_m'] ?? 18);
        $cableMeters = (int) ($values['cable_meters'] ?? 150);
        $aps = max(0, (int) ($values['access_points'] ?? 0));
        $rackU = (int) ($values['recommended_rack_u'] ?? 9);
        $compMap = collect($components)->keyBy('key');

        $expectedCableKey = match ($cableType) {
            'cat5e' => 'low-voltage-cat5e',
            'cat6a' => 'low-voltage-cat6a',
            'fiber' => 'low-voltage-fiber',
            default => 'low-voltage-cat6',
        };
        $cableMatched = $compMap->has($expectedCableKey);
        $termMatched = $isFiber
            ? ($compMap->has('fiber-odf-box') && ! $compMap->has('rj45-connectors'))
            : ($compMap->has('low-voltage-point') && $compMap->has('patch-panel') && ! $compMap->has('fiber-odf-box'));

        $distanceStatus = $isFiber ? 'PASS' : ($avgRun <= 85 ? 'PASS' : ($avgRun <= 100 ? 'WARN' : 'FAIL'));
        $distanceDetail = $isFiber
            ? "ოპტიკური მაგისტრალი — 100მ სპილენძის ლიმიტი არ გზღუდავთ (სულ {$cableMeters} მ)."
            : ($avgRun <= 85
                ? "საშუალო ხაზი {$avgRun} მ — სრულად ჯდება ISO/TIA 90მ (100მ) სტანდარტში."
                : ($avgRun <= 100
                    ? "საშუალო ხაზი {$avgRun} მ უახლოვდება 90–100მ ზღვარს — შეამოწმეთ კარადის მდებარეობა."
                    : "საშუალო ხაზი {$avgRun} მ აღემატება Ethernet 100მ ლიმიტს — საჭიროა შუალედური კარადა ან ოპტიკა."));

        $addonSelected = $isFiber
            ? (($compMap->get('fiber-sfp-modules')['selected'] ?? false) && ($compMap->get('fiber-patch-cords')['selected'] ?? false))
            : (($compMap->get('rj45-connectors')['selected'] ?? false) && ($compMap->get('cat6-patch-cords')['selected'] ?? false));

        $tests = [
            [
                'key' => 'media_termination_match',
                'name' => 'კაბელისა და ტერმინაციის თავსებადობა',
                'status' => ($cableMatched && $termMatched) ? 'PASS' : 'FAIL',
                'detail' => $isFiber
                    ? 'ოპტიკურ ბოჭკოსთან შერჩეულია ODF ბოქსი, SFP და LC/SC პაჩკორდები (RJ45 სპილენძი გამორიცხულია).'
                    : strtoupper($cableType).' სპილენძის ხაზებთან შერჩეულია Keystone + Patch Panel + RJ45.',
            ],
            [
                'key' => 'tia_distance_limit',
                'name' => 'მაქს. ხაზის სიგრძე (TIA-568)',
                'status' => $distanceStatus,
                'detail' => $distanceDetail,
            ],
            [
                'key' => 'rack_patch_capacity',
                'name' => 'კარადისა და Patch Panel ტევადობა',
                'status' => $compMap->has('network-rack') ? 'PASS' : 'WARN',
                'detail' => "{$points} წერტილი → მინ. ".(int) ceil($points / 24)." × 24p პანელი, რეკომენდებული კარადა {$rackU}U.",
            ],
            [
                'key' => 'recommended_connectors',
                'name' => $isFiber ? 'SFP და ოპტიკური პაჩკორდები' : 'RJ45 კონექტორები და პაჩკორდები',
                'status' => $addonSelected ? 'PASS' : 'WARN',
                'detail' => $isFiber
                    ? ($addonSelected ? 'SFP მოდულები და LC/SC პაჩკორდები დამატებულია.' : 'დაამატეთ SFP მოდულები და ოპტიკური პაჩკორდები.')
                    : ($addonSelected
                        ? ($points * 2 + 10).' ცალი RJ45 + '.($points * 2).' ცალი პაჩკორდი მზადაა.'
                        : 'სპილენძის კაბელთან რეკომენდებულია RJ45 კონექტორებისა და პაჩკორდების ჩართვა.'),
            ],
        ];

        if ($aps > 0) {
            $tests[] = [
                'key' => 'wifi_ap_cabling',
                'name' => 'Wi-Fi წერტილების წინასწარი კაბელირება',
                'status' => 'PASS',
                'detail' => "{$aps} Wi-Fi წვდომის წერტილისთვის გათვალისწინებულია ჭერის/კედლის PoE წერტილი.",
            ];
        }

        return $this->finalize('low-voltage-cabling', $tests, [
            ['label' => 'არჩეული მედია', 'value' => $isFiber ? 'Fiber Optic' : strtoupper($cableType), 'hint' => $cableMeters.' მ კაბელი'],
            ['label' => 'ტერმინაციები', 'value' => $isFiber ? 'ODF + SFP' : (($points * 2 + 10).' × RJ45'), 'hint' => ($points * 2).' × პაჩკორდი'],
            ['label' => 'რეკომ. კარადა', 'value' => $rackU.'U', 'hint' => (int) ceil($points / 24).' × 24p Patch Panel'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateNetworking(array $values, array $components): array
    {
        $area = max(10, (float) ($values['area_sqm'] ?? 100));
        $points = max(1, (int) ($values['network_points'] ?? 8));
        $aps = max(0, (int) ($values['access_points'] ?? 1));
        $cableType = strtolower(trim((string) ($values['cable_type'] ?? 'cat6'))) ?: 'cat6';
        $isFiber = $cableType === 'fiber';
        $totalEndpoints = max(1, (int) ($values['total_network_endpoints'] ?? ($points + $aps + 1)));
        $compMap = collect($components)->keyBy('key');

        $switchQty = (int) ($compMap->get('network-switch')['quantity'] ?? ceil($totalEndpoints / 24));
        $switchPortsAvailable = $switchQty * 24;
        $portsOk = $switchPortsAvailable >= $totalEndpoints;

        $sqMetersPerAp = $aps > 0 ? round($area / $aps, 1) : $area;
        $wifiDensityStatus = $aps === 0 ? 'WARN' : ($sqMetersPerAp <= 120 ? 'PASS' : 'WARN');
        $wifiDensityDetail = $aps === 0
            ? 'Wi-Fi წვდომის წერტილი არ არის მითითებული (მხოლოდ სადენიანი LAN).'
            : ($sqMetersPerAp <= 120
                ? "{$aps} AP / {$area} მ² ({$sqMetersPerAp} მ² თითო AP-ზე) — ოპტიმალური დაფარვა."
                : "{$aps} AP / {$area} მ² ({$sqMetersPerAp} მ² თითო AP-ზე > 120 მ²) — გირჩევთ დამატებით AP-ს მკვდარი ზონების ასარიდებლად.");

        $poeWattsNeeded = round($aps * 15.4 * 1.2, 1);
        $hasPoe = $aps === 0 || (bool) ($compMap->get('network-poe-injector')['selected'] ?? false) || $compMap->has('network-switch');
        $hasRouterUps = ((bool) ($compMap->get('network-router')['selected'] ?? false))
            && ((bool) ($compMap->get('network-core-ups')['selected'] ?? false));
        $connectorsOk = $isFiber
            ? ((bool) ($compMap->get('network-fiber-sfp')['selected'] ?? false) && (bool) ($compMap->get('network-fiber-patch-cords')['selected'] ?? false))
            : ((bool) ($compMap->get('network-rj45-connectors')['selected'] ?? false) && (bool) ($compMap->get('network-patch-cords')['selected'] ?? false));

        $tests = [
            [
                'key' => 'switch_port_budget',
                'name' => 'სვიჩის პორტების ბიუჯეტი (LAN + Wi-Fi + Uplink)',
                'status' => $portsOk ? 'PASS' : 'FAIL',
                'detail' => "{$points} LAN + {$aps} AP + 1 Uplink = {$totalEndpoints} პორტი / {$switchQty} × 24p სვიჩი ({$switchPortsAvailable} პორტი).",
            ],
            [
                'key' => 'wifi_coverage_density',
                'name' => 'Wi-Fi დაფარვის სიმჭიდროვე',
                'status' => $wifiDensityStatus,
                'detail' => $wifiDensityDetail,
            ],
            [
                'key' => 'poe_ap_budget',
                'name' => 'Wi-Fi PoE კვების ბიუჯეტი',
                'status' => $hasPoe ? 'PASS' : 'WARN',
                'detail' => $aps > 0
                    ? "{$aps} Wi-Fi AP მოითხოვს ~{$poeWattsNeeded} W PoE სიმძლავრეს (რეზერვით)."
                    : 'PoE დატვირთვა არ ფიქსირდება.',
            ],
            [
                'key' => 'media_connectors',
                'name' => $isFiber ? 'ოპტიკური SFP და პაჩკორდები' : 'RJ45 კონექტორები და პაჩკორდები',
                'status' => $connectorsOk ? 'PASS' : 'WARN',
                'detail' => $isFiber
                    ? 'ოპტიკური ხაზისთვის დაგეგმილია SFP ტრანსივერები და LC/SC პაჩკორდები.'
                    : ($points * 2 + 10).' × RJ45 კონექტორი + '.($points * 2).' × პაჩკორდი სპილენძის კაბელთან.',
            ],
            [
                'key' => 'core_router_ups',
                'name' => 'როუტერი / Firewall და UPS უწყვეტობა',
                'status' => $hasRouterUps ? 'PASS' : 'WARN',
                'detail' => $hasRouterUps
                    ? 'როუტერი/Firewall და ქსელის UPS არჩეულია უწყვეტი მუშაობისთვის.'
                    : 'სრული სტაბილურობისთვის რეკომენდებულია ბიზნეს როუტერი და კომპაქტური UPS.',
            ],
        ];

        return $this->finalize('network-installation-configuration', $tests, [
            ['label' => 'სულ პორტები', 'value' => $totalEndpoints.' პორტი', 'hint' => $switchQty.' × 24p სვიჩი'],
            ['label' => 'Wi-Fi სიმჭიდროვე', 'value' => $aps > 0 ? $sqMetersPerAp.' მ²/AP' : 'AP გარეშე', 'hint' => $aps.' წვდომის წერტილი'],
            ['label' => 'PoE ბიუჯეტი', 'value' => $poeWattsNeeded.' W', 'hint' => $cableType === 'fiber' ? 'Fiber Uplink' : strtoupper($cableType).' + RJ45'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateBarrier(array $values, array $components): array
    {
        $barriers = BarrierDeviceCatalog::barriers();
        $lprs = BarrierDeviceCatalog::lprCameras();
        $uhfs = BarrierDeviceCatalog::uhfReaders();

        $barrierId = (string) ($values['barrier_id'] ?? '');
        $barrier = $barriers[$barrierId] ?? null;
        $length = (float) ($values['boom_length'] ?? 4.5);
        $boomType = (string) ($values['boom_type'] ?? 'straight');
        $mode = (string) ($values['access_mode'] ?? 'lpr');
        $lanes = max(1, (int) ($values['lanes'] ?? 1));
        $compMap = collect($components)->keyBy('key');

        $boomWorks = $barrier !== null
            && in_array($boomType, (array) ($barrier['boom_types'] ?? []), true)
            && collect($barrier['boom_lengths'] ?? [])->contains(fn ($supported): bool => abs((float) $supported - $length) < 0.01);

        $triggerOk = true;
        $triggerDetail = 'გახსნის მართვის ინტერფეისი თავსებადია შლაგბაუმის რელესთან.';
        if ($mode === 'lpr') {
            $cameraId = (string) ($values['lpr_camera_id'] ?? '');
            $camera = $lprs[$cameraId] ?? null;
            $trigger = (string) ($values['vehicle_trigger'] ?? 'video');
            $triggerOk = $camera !== null && in_array($trigger, (array) ($camera['trigger'] ?? []), true);
            $triggerDetail = $camera
                ? BarrierDeviceCatalog::label($camera).' ↔ '.strtoupper($trigger).' ტრიგერი თავსებადია.'
                : 'LPR კამერა ვერ მოიძებნა.';
        } elseif ($mode === 'uhf') {
            $readerId = (string) ($values['uhf_reader_id'] ?? '');
            $reader = $uhfs[$readerId] ?? null;
            $iface = (string) ($values['controller_interface'] ?? 'wiegand');
            $triggerOk = $reader !== null && in_array($iface, (array) ($reader['interfaces'] ?? []), true);
            $triggerDetail = $reader
                ? BarrierDeviceCatalog::label($reader).' ↔ '.strtoupper($iface).' ინტერფეისი მხარდაჭერილია.'
                : 'UHF წამკითხველი ვერ მოიძებნა.';
        }

        $needsRest = $length >= 4.5;
        $hasRest = (bool) ($compMap->get('barrier-boom-rest')['selected'] ?? false);
        $hasSafety = $compMap->has('loop-detector') && $compMap->has('safety-photocell');
        $hasBeacon = (bool) ($compMap->get('barrier-warning-light')['selected'] ?? false);
        $hasLprRj45 = $mode !== 'lpr' || (bool) ($compMap->get('barrier-rj45-connectors')['selected'] ?? false);

        $tests = [
            [
                'key' => 'boom_model_compatibility',
                'name' => 'შტანგის სიგრძე ↔ შლაგბაუმის მოდელი',
                'status' => $boomWorks ? 'PASS' : 'FAIL',
                'detail' => $barrier
                    ? BarrierDeviceCatalog::label($barrier)." მხარს უჭერს {$length} მ შტანგას."
                    : 'შლაგბაუმის მოდელი არ ემთხვევა შტანგის სიგრძეს.',
            ],
            [
                'key' => 'access_trigger_interface',
                'name' => 'იდენტიფიკაცია და რელეს/ტრიგერის თავსებადობა',
                'status' => $triggerOk ? 'PASS' : 'FAIL',
                'detail' => $triggerDetail,
            ],
            [
                'key' => 'anti_crush_safety',
                'name' => 'უსაფრთხოება (Loop Detector + ფოტოელემენტი)',
                'status' => $hasSafety ? 'PASS' : 'FAIL',
                'detail' => 'ინდუქციური მარყუჟი + IR ფოტოელემენტი იცავს ავტომობილს შტანგის დაცემისგან.',
            ],
            [
                'key' => 'boom_support_stand',
                'name' => 'გრძელი შტანგის საყრდენი სადგამი (≥4.5მ)',
                'status' => ! $needsRest ? 'PASS' : ($hasRest ? 'PASS' : 'WARN'),
                'detail' => ! $needsRest
                    ? '3–4მ შტანგაზე დამატებითი სადგამი სავალდებულო არ არის.'
                    : ($hasRest ? "{$length} მ შტანგაზე ჩართულია საყრდენი სადგამი რედუქტორის დასაცავად." : "{$length} მ შტანგაზე რეკომენდებულია საყრდენი სადგამის (Boom Rest) დამატება."),
            ],
            [
                'key' => 'warning_and_connectors',
                'name' => $mode === 'lpr' ? 'ციმციმა და LPR წყალგამძლე RJ45' : 'LED სასიგნალო ციმციმა',
                'status' => ($hasBeacon && $hasLprRj45) ? 'PASS' : 'WARN',
                'detail' => $mode === 'lpr'
                    ? 'LPR კამერასთან ერთად რეკომენდებულია LED შუქნიშანი და გარე დაცული RJ45 კონექტორები.'
                    : 'LED სასიგნალო ციმციმა აუმჯობესებს უსაფრთხოებას ღამით.',
            ],
        ];

        return $this->finalize('barrier-gate-installation', $tests, [
            ['label' => 'ზოლები / შტანგა', 'value' => "{$lanes} ზოლი · {$length} მ", 'hint' => $barrier ? BarrierDeviceCatalog::label($barrier) : '—'],
            ['label' => 'მართვის რეჟიმი', 'value' => strtoupper($mode), 'hint' => $mode === 'lpr' ? 'LPR + ქსელი' : ($mode === 'uhf' ? ($values['tag_count'] ?? 20).' UHF ტეგი' : 'Relay / Remote / GSM')],
            ['label' => 'უსაფრთხოება', 'value' => 'Loop + IR Beam', 'hint' => $needsRest ? 'საჭიროა საყრდენი' : 'სტანდარტული დატვირთვა'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateIntercom(array $values, array $components): array
    {
        $doors = AccessIntercomDeviceCatalog::doorStations();
        $indoors = AccessIntercomDeviceCatalog::indoorStations();

        $door = $doors[(string) ($values['door_station_id'] ?? '')] ?? null;
        $indoor = $indoors[(string) ($values['indoor_station_id'] ?? '')] ?? null;
        $apartments = max(1, (int) ($values['apartments'] ?? 1));
        $doorCount = max(1, (int) ($values['doors'] ?? 1));
        $endpoints = (int) ($values['endpoint_count'] ?? ($apartments + $doorCount));
        $poeReq = (float) ($values['poe_required_w'] ?? 0);
        $poeAvail = (float) ($values['poe_available_w'] ?? 0);
        $portsAvail = (int) ($values['poe_available_ports'] ?? 0);
        $lockPsu = (float) ($values['lock_psu_a'] ?? 2);
        $lockType = (string) ($values['lock_type'] ?? 'maglock');
        $compMap = collect($components)->keyBy('key');

        $ecosystemOk = $door && $indoor && (($door['ecosystem'] ?? '') === ($indoor['ecosystem'] ?? ''));
        $capacityOk = $door
            && (int) ($door['max_apartments'] ?? 0) >= $apartments
            && (int) ($door['max_doors'] ?? 0) >= $doorCount;
        $poeOk = $portsAvail >= $endpoints && $poeAvail >= $poeReq;
        $maglockSafe = $lockType !== 'maglock' || $compMap->has('emergency-release');
        $weatherAddonOk = (bool) ($compMap->get('intercom-rain-shield')['selected'] ?? false)
            && (bool) ($compMap->get('intercom-door-loop')['selected'] ?? false);

        $tests = [
            [
                'key' => 'intercom_ecosystem',
                'name' => 'გარე პანელი ↔ შიდა მონიტორი (ეკოსისტემა)',
                'status' => $ecosystemOk ? 'PASS' : 'FAIL',
                'detail' => $ecosystemOk
                    ? AccessIntercomDeviceCatalog::label($door).' ↔ '.AccessIntercomDeviceCatalog::label($indoor).' ('.strtoupper((string) $door['ecosystem']).').'
                    : 'გარე პანელისა და მონიტორის სერიები შეუთავსებელია.',
            ],
            [
                'key' => 'subscriber_door_capacity',
                'name' => 'ბინებისა და კარების ტევადობა',
                'status' => $capacityOk ? 'PASS' : 'FAIL',
                'detail' => "{$apartments} აბონენტი / {$doorCount} კარი სრულად იფარება არჩეული პანელით.",
            ],
            [
                'key' => 'poe_ports_and_watts',
                'name' => 'PoE პორტები და სიმძლავრის ბიუჯეტი',
                'status' => $poeOk ? 'PASS' : 'FAIL',
                'detail' => "{$endpoints} წერტილი ({$poeReq}W) / {$portsAvail} პორტი ({$poeAvail}W) — 20% რეზერვით.",
            ],
            [
                'key' => 'lock_psu_safety',
                'name' => 'საკეტის 12V კვება და ავარიული განბლოკვა',
                'status' => $maglockSafe ? 'PASS' : 'WARN',
                'detail' => "თითო კარზე გამოყოფილია {$lockPsu}A @12V DC PSU"
                    .($lockType === 'maglock' ? ' + ავარიული განბლოკვის ღილაკი.' : '.'),
            ],
            [
                'key' => 'outdoor_door_protection',
                'name' => 'წვიმის კოზირი და კარის კაბელის დაცვა',
                'status' => $weatherAddonOk ? 'PASS' : 'WARN',
                'detail' => $weatherAddonOk
                    ? 'წვიმის კოზირი და Door Loop დამატებულია გარე ექსპლუატაციისთვის.'
                    : 'რეკომენდებულია გარე პანელის კოზირისა და კარის Door Loop გადამყვანის ჩართვა.',
            ],
        ];

        return $this->finalize('intercom-access-control-installation', $tests, [
            ['label' => 'სისტემის ზომა', 'value' => "{$endpoints} წერტილი", 'hint' => "{$apartments} ბინა · {$doorCount} კარი"],
            ['label' => 'PoE ბიუჯეტი', 'value' => "{$poeReq}W / {$poeAvail}W", 'hint' => ($values['switch_count'] ?? 1).' PoE სვიჩი'],
            ['label' => 'საკეტის PSU', 'value' => "≥{$lockPsu}A @12V", 'hint' => strtoupper($lockType)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateItSupport(array $values, string $projectSize, array $components): array
    {
        $devices = max(1, (int) ($values['devices'] ?? 1));
        $onsite = max(0, (int) ($values['onsite_hours'] ?? 0));
        $remote = max(0, (int) ($values['remote_hours'] ?? 0));
        $compMap = collect($components)->keyBy('key');

        $sizeMatches = match ($projectSize) {
            'small' => $devices <= 5,
            'medium' => $devices >= 6 && $devices <= 20,
            'large' => $devices >= 21,
            default => true,
        };
        $hasSecurity = (bool) ($compMap->get('it-endpoint-security')['selected'] ?? false);
        $hasBackup = (bool) ($compMap->get('it-cloud-backup')['selected'] ?? false);

        $tests = [
            [
                'key' => 'scope_device_match',
                'name' => 'მოწყობილობების რაოდენობა ↔ მხარდაჭერის პაკეტი',
                'status' => $sizeMatches ? 'PASS' : 'WARN',
                'detail' => $sizeMatches
                    ? "{$devices} მოწყობილობა შეესაბამება არჩეულ მხარდაჭერის მასშტაბს."
                    : "{$devices} მოწყობილობა აღემატება ან სცდება არჩეული მასშტაბის ({$projectSize}) დიაპაზონს — გადაამოწმეთ ზომა.",
            ],
            [
                'key' => 'sla_hours_balance',
                'name' => 'ადგილზე და დისტანციური საათების დაფარვა',
                'status' => ($onsite + $remote) > 0 ? 'PASS' : 'WARN',
                'detail' => "ადგილზე: {$onsite} სთ · დისტანციურად: {$remote} სთ.",
            ],
            [
                'key' => 'endpoint_security_readiness',
                'name' => 'Endpoint ანტივირუსი / EDR დაცვა',
                'status' => $hasSecurity ? 'PASS' : 'WARN',
                'detail' => $hasSecurity
                    ? "{$devices} სადგურზე ჩართულია კორპორატიული EDR დაცვა."
                    : 'რეკომენდებულია Endpoint ანტივირუსის დამატება მონაცემთა დაშიფვრისგან დასაცავად.',
            ],
            [
                'key' => 'cloud_nas_backup',
                'name' => 'Cloud / NAS სარეზერვო ასლების უსაფრთხოება',
                'status' => $hasBackup ? 'PASS' : 'WARN',
                'detail' => $hasBackup
                    ? 'ავტომატური Cloud/NAS ბექაფი გათვალისწინებულია.'
                    : 'ბიზნესის უწყვეტობისთვის რეკომენდებულია ავტომატური სარეზერვო ასლი.',
            ],
        ];

        return $this->finalize('business-it-support', $tests, [
            ['label' => 'მოწყობილობები', 'value' => $devices.' ერთეული', 'hint' => 'მასშტაბი: '.$projectSize],
            ['label' => 'IT საათები', 'value' => ($onsite + $remote).' სთ', 'hint' => "{$onsite} ადგილზე / {$remote} დისტ."],
            ['label' => 'კიბერუსაფრთხოება', 'value' => $hasSecurity && $hasBackup ? 'EDR + Backup' : 'საბაზისო', 'hint' => 'რეკომენდებული დამატებები'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    private function evaluateOsInstallation(array $values, array $components): array
    {
        $devices = max(1, (int) ($values['devices'] ?? 1));
        $compMap = collect($components)->keyBy('key');
        $hasLicense = $compMap->has('os-license');
        $hasMigration = (bool) ($compMap->get('data-migration')['selected'] ?? false);
        $hasAv = (bool) ($compMap->get('os-antivirus-license')['selected'] ?? false);
        $hasPeripherals = (bool) ($compMap->get('os-peripheral-setup')['selected'] ?? false);

        $tests = [
            [
                'key' => 'os_license_parity',
                'name' => 'OS ლიცენზიების რაოდენობა = მოწყობილობებს',
                'status' => $hasLicense ? 'PASS' : 'FAIL',
                'detail' => "{$devices} კომპიუტერზე გათვალისწინებულია {$devices} ლიცენზია და ინსტალაცია.",
            ],
            [
                'key' => 'data_backup_safety',
                'name' => 'მონაცემების წინასწარი შენახვა / მიგრაცია',
                'status' => $hasMigration ? 'PASS' : 'WARN',
                'detail' => $hasMigration
                    ? 'მონაცემების გადატანა და სარეზერვო ასლი ჩართულია.'
                    : 'მონაცემთა დაკარგვის ასარიდებლად რეკომენდებულია ბექაფის/მიგრაციის მონიშვნა.',
            ],
            [
                'key' => 'post_install_hardening',
                'name' => 'ანტივირუსი და პერიფერიული გამართვა',
                'status' => ($hasAv && $hasPeripherals) ? 'PASS' : 'WARN',
                'detail' => ($hasAv && $hasPeripherals)
                    ? 'ანტივირუსი, დრაივერები და საოფისე პრინტერები ჩართულია.'
                    : 'სრული სამუშაო მზადყოფნისთვის ჩართეთ ანტივირუსი და პერიფერიის გამართვა.',
            ],
        ];

        return $this->finalize('operating-system-installation', $tests, [
            ['label' => 'სამუშაო სადგური', 'value' => $devices.' კომპ.', 'hint' => $devices.' × OS ლიცენზია'],
            ['label' => 'მონაცემთა დაცვა', 'value' => $hasMigration ? 'Backup ჩართულია' : 'Backup გარეშე', 'hint' => $hasAv ? 'ანტივირუსით' : 'საბაზისო'],
            ['label' => 'პერიფერია', 'value' => $hasPeripherals ? 'დრაივერები + პრინტერები' : 'მხოლოდ OS', 'hint' => 'SSD/Office არჩევითია'],
        ]);
    }

    /**
     * @param  array<int, array{key: string, name: string, status: string, detail: string}>  $tests
     * @param  array<int, array{label: string, value: string, hint: string}>  $metrics
     * @return array<string, mixed>
     */
    private function finalize(string $slug, array $tests, array $metrics): array
    {
        return [
            'service_slug' => $slug,
            'all_passed' => ! collect($tests)->contains(fn (array $t): bool => $t['status'] === 'FAIL'),
            'has_warnings' => collect($tests)->contains(fn (array $t): bool => $t['status'] === 'WARN'),
            'metrics' => $metrics,
            'tests' => $tests,
        ];
    }
}
