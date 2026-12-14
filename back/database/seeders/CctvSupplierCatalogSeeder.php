<?php

namespace Database\Seeders;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Support\Calculators\CctvSupplierDirectory;
use Illuminate\Database\Seeder;

/**
 * Populates canonical CCTV technical_specs (IP vs Analog, channels, SATA bays,
 * bandwidth, RAID, PoE budgets, UPS specs), Intellcom Group supplier metadata,
 * verified Intellcom offers, and admin-only product/category URLs.
 *
 * Production-safe & non-destructive:
 * - Never overwrites admin-entered prices or supplier assignments.
 * - Never touches purchase_price / sale_price on storage or camera-installation.
 */
final class CctvSupplierCatalogSeeder extends Seeder
{
    public const INTELLCOM_SUPPLIER_NAME = CctvSupplierDirectory::INTELLCOM_NAME;

    public const SOURCE_VERIFIED_DATE = '2026-12-14';

    public function run(): void
    {
        $intellcom = Supplier::query()->firstOrCreate(
            ['name' => self::INTELLCOM_SUPPLIER_NAME],
            [
                'phone' => '+995 32 2 98 98 49',
                'email' => 'sale@intellcom.net',
                'website' => 'https://www.intellcom.ge/',
                'notes' => 'ინტელკომ ჯგუფი — გიორგი ტერევერკოს I შესახვევი 42, თბილისი. CCTV (Uniview/HiLook/Hikvision), PoE სვიჩები, UPS და AGM/LiFePO4 აკუმულატორები.',
                'is_active' => true,
            ],
        );

        $service = Service::query()
            ->where('slug', 'security-camera-installation')
            ->first();

        if (! $service) {
            return;
        }

        $items = QuoteCatalogItem::query()
            ->where('service_id', $service->getKey())
            ->get()
            ->keyBy('component_key');

        foreach ($this->catalogMetadata() as $key => $meta) {
            /** @var QuoteCatalogItem|null $item */
            $item = $items->get($key);
            if (! $item) {
                continue;
            }

            $existingSpecs = is_array($item->technical_specs) ? $item->technical_specs : [];
            $mergedSpecs = array_replace($meta['specs'], $existingSpecs);

            $updates = [];
            if ($mergedSpecs !== $existingSpecs) {
                $updates['technical_specs'] = $mergedSpecs;
            }

            if (blank($item->brand) && filled($meta['brand'] ?? null)) {
                $updates['brand'] = $meta['brand'];
            }

            if (blank($item->model) && filled($meta['model'] ?? null)) {
                $updates['model'] = $meta['model'];
            }

            if (blank($item->notes) && filled($meta['notes'] ?? null)) {
                $updates['notes'] = $meta['notes'];
            }

            if (blank($item->supplier_url)) {
                $fallbackUrl = CctvSupplierDirectory::neotechUrlForKey($key)
                    ?? CctvSupplierDirectory::intellcomUrlForKey($key);
                if ($fallbackUrl) {
                    $updates['supplier_url'] = $fallbackUrl;
                }
            }

            if ($updates !== []) {
                $item->update($updates);
            }
        }

        foreach ($this->verifiedIntellcomOffers() as $entry) {
            /** @var QuoteCatalogItem|null $item */
            $item = $items->get($entry['component_key']);
            if (! $item) {
                continue;
            }

            $offer = SupplierOffer::query()->firstOrCreate(
                [
                    'quote_catalog_item_id' => $item->getKey(),
                    'supplier_id' => $intellcom->getKey(),
                ],
                [
                    'product_url' => $entry['product_url'],
                    'purchase_price' => $entry['price'],
                    'currency' => 'GEL',
                    'exchange_rate' => 1,
                    'minimum_order_quantity' => 1,
                    'is_preferred' => $item->supplierOffers()->doesntExist(),
                    'is_active' => true,
                    'notes' => $entry['notes'],
                ],
            );

            if (blank($offer->product_url)) {
                $offer->update(['product_url' => $entry['product_url']]);
            }
        }

        $this->seedAllCanonicalServicesSupplierUrlsAndMetadata();
    }

    private function seedAllCanonicalServicesSupplierUrlsAndMetadata(): void
    {
        $extraMeta = $this->multiServiceMetadata();

        QuoteCatalogItem::query()
            ->whereHas('service', fn ($q) => $q->whereIn('slug', [
                'security-camera-installation',
                'low-voltage-cabling',
                'network-installation-configuration',
                'barrier-gate-installation',
                'intercom-access-control-installation',
                'business-it-support',
                'operating-system-installation',
            ]))
            ->each(function (QuoteCatalogItem $item) use ($extraMeta): void {
                $key = (string) $item->component_key;
                $meta = $extraMeta[$key] ?? null;
                $updates = [];

                if ($meta) {
                    $existingSpecs = is_array($item->technical_specs) ? $item->technical_specs : [];
                    $mergedSpecs = array_replace($meta['specs'] ?? [], $existingSpecs);
                    if ($mergedSpecs !== $existingSpecs) {
                        $updates['technical_specs'] = $mergedSpecs;
                    }
                    if (blank($item->brand) && filled($meta['brand'] ?? null)) {
                        $updates['brand'] = $meta['brand'];
                    }
                    if (blank($item->model) && filled($meta['model'] ?? null)) {
                        $updates['model'] = $meta['model'];
                    }
                    if (blank($item->notes) && filled($meta['notes'] ?? null)) {
                        $updates['notes'] = $meta['notes'];
                    }
                }

                if (blank($item->supplier_url)) {
                    $fallbackUrl = CctvSupplierDirectory::neotechUrlForKey($key)
                        ?? CctvSupplierDirectory::intellcomUrlForKey($key);
                    if ($fallbackUrl !== null) {
                        $updates['supplier_url'] = $fallbackUrl;
                    }
                }

                if ($updates !== []) {
                    $item->update($updates);
                }
            });
    }

    /** @return array<string, array<string, mixed>> */
    private function multiServiceMetadata(): array
    {
        return [
            'cctv-rj45-connectors' => [
                'brand' => 'Ugreen / Ruijie / Hikvision',
                'model' => 'Cat6 Pass-Through RJ45 (Pack)',
                'notes' => 'Cat6 RJ45 კონექტორები IP კამერების კაბელის დასრულებისთვის.',
            ],
            'cctv-bnc-dc-connectors' => [
                'brand' => 'SafeTech Pro',
                'model' => 'BNC + DC Male/Female Kit',
                'notes' => 'ანალოგური HD კამერების BNC + 12V კვების კონექტორები.',
            ],
            'cctv-junction-box' => [
                'brand' => 'Hikvision',
                'model' => 'DS-1280ZJ-XS / Outdoor Box',
                'notes' => 'წყალგამძლე სამონტაჟო ყუთი კამერის კონექტორებისთვის.',
            ],
            'rj45-connectors' => [
                'brand' => 'Legrand / Digitus / Ruijie',
                'model' => 'Cat6 8P8C RJ45 Plug',
                'notes' => 'RJ45 კონექტორები სტრუქტურული ქსელის კაბელისთვის.',
            ],
            'cat6-patch-cords' => [
                'brand' => 'Digitus / Ubiquiti',
                'model' => 'Cat6 UTP Patch Cord 0.5m–2m',
                'notes' => 'ქარხნულად ტესტირებული Cat6 პაჩკორდი კარადისა და როზეტებისთვის.',
            ],
            'network-rj45-connectors' => [
                'brand' => 'Legrand / Digitus / Ruijie',
                'model' => 'Cat6 8P8C RJ45 Plug',
                'notes' => 'RJ45 კონექტორები ქსელის კაბელისთვის.',
            ],
            'network-patch-cords' => [
                'brand' => 'Digitus / Ubiquiti',
                'model' => 'Cat6 UTP Patch Cord 0.5m–2m',
                'notes' => 'ქარხნულად ტესტირებული პაჩკორდები სვიჩსა და წერტილებს შორის.',
            ],
            'fiber-sfp-modules' => [
                'brand' => 'MikroTik / TP-Link / Ubiquiti',
                'model' => '1.25G / 10G SFP LC SM/MM',
                'notes' => 'ოპტიკური SFP ტრანსივერი ბოჭკოვანი ხაზის სვიჩთან მისაერთებლად.',
            ],
            'network-fiber-sfp' => [
                'brand' => 'MikroTik / TP-Link / Ubiquiti',
                'model' => '1.25G / 10G SFP LC SM/MM',
                'notes' => 'ოპტიკური SFP ტრანსივერი ქსელური სვიჩის uplink-ისთვის.',
            ],
            'network-router' => [
                'brand' => 'MikroTik / Ubiquiti',
                'model' => 'RB5009 / Cloud Gateway',
                'notes' => 'ბიზნეს როუტერი VLAN, VPN და Dual-WAN ფუნქციონალით.',
            ],
            'network-core-ups' => [
                'brand' => 'Hikvision / KSTAR',
                'model' => 'DS-UPS1000 (1000VA / 600W)',
                'notes' => 'უწყვეტი კვება როუტერისა და ძირითადი სვიჩისთვის.',
            ],
            'barrier-boom-rest' => [
                'brand' => 'ZKTeco / Hikvision',
                'model' => 'Boom Support Stand (Adjustable)',
                'notes' => 'შტანგის საყრდენი სადგამი 4.5მ–6მ შლაგბაუმებისთვის.',
            ],
            'barrier-warning-light' => [
                'brand' => 'ZKTeco / Hikvision',
                'model' => 'LED Flashing Beacon 12–220V',
                'notes' => 'LED სასიგნალო ციმციმა შესასვლელ-გასასვლელი ზოლისთვის.',
            ],
            'barrier-rj45-connectors' => [
                'brand' => 'Ubiquiti / Hikvision',
                'model' => 'IP67 Shielded Outdoor RJ45',
                'notes' => 'წყალგამძლე RJ45 კონექტორები LPR კამერის კაბელისთვის.',
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function catalogMetadata(): array
    {
        return [
            'ip-camera-2mp' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'max_resolution_mp' => 2,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 6,
                ],
            ],
            'ip-camera-4mp' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'max_resolution_mp' => 4,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 8,
                ],
            ],
            'ip-camera-8mp' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'max_resolution_mp' => 8,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 10,
                ],
            ],
            'analog-camera' => [
                'specs' => [
                    'signal_type' => 'analog',
                    'max_resolution_mp' => 2,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 4.5,
                ],
            ],
            'analog-camera-5mp' => [
                'brand' => 'HiWatch / Hikvision',
                'model' => 'DS-T500(C) 5MP HD-TVI',
                'notes' => '5MP ანალოგური HD-TVI კამერა (თავსებადია მხოლოდ DVR / XVR ჩამწერთან).',
                'specs' => [
                    'signal_type' => 'analog',
                    'max_resolution_mp' => 5,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 5.5,
                ],
            ],
            'analog-camera-8mp' => [
                'brand' => 'Hikvision',
                'model' => 'DS-2CE16U1T-ITF 8MP / 4K Turbo HD',
                'notes' => '8MP / 4K ანალოგური Turbo HD კამერა (თავსებადია მხოლოდ 8MP DVR / XVR-თან).',
                'specs' => [
                    'signal_type' => 'analog',
                    'max_resolution_mp' => 8,
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 6.5,
                ],
            ],
            'nvr-4ch-40mbps' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'recorder_type' => 'nvr',
                    'channels' => 4,
                    'incoming_bandwidth_mbps' => 40,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 1,
                    'max_hdd_tb' => 8,
                    'raid_levels' => ['none'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 15,
                ],
            ],
            'nvr-8ch-80mbps' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'recorder_type' => 'nvr',
                    'channels' => 8,
                    'incoming_bandwidth_mbps' => 80,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 1,
                    'max_hdd_tb' => 8,
                    'raid_levels' => ['none'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 18,
                ],
            ],
            'nvr-16ch-160mbps' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'recorder_type' => 'nvr',
                    'channels' => 16,
                    'incoming_bandwidth_mbps' => 160,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 2,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none', 'raid1'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 22,
                ],
            ],
            'nvr-32ch-256mbps' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'recorder_type' => 'nvr',
                    'channels' => 32,
                    'incoming_bandwidth_mbps' => 256,
                    'max_resolution_mp' => 12,
                    'sata_bays' => 4,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none', 'raid1', 'raid5'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 30,
                ],
            ],
            'nvr-64ch-320mbps' => [
                'brand' => 'Hikvision',
                'model' => 'DS-8664NI-I8 64-ch NVR (8 SATA / RAID)',
                'specs' => [
                    'signal_type' => 'ip',
                    'recorder_type' => 'nvr',
                    'channels' => 64,
                    'incoming_bandwidth_mbps' => 320,
                    'max_resolution_mp' => 12,
                    'sata_bays' => 8,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none', 'raid1', 'raid5'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => true,
                    'power_watts' => 45,
                ],
            ],
            'dvr-4ch' => [
                'brand' => 'Hikvision',
                'model' => 'iDS-7104HUHI-M1/S 4-ch AcuSense DVR',
                'notes' => '4-არხიანი HD-TVI/AHD/CVI DVR ჩამწერი (5MP/8MP მხარდაჭერით, 1 SATA 10TB-მდე).',
                'specs' => [
                    'signal_type' => 'analog',
                    'recorder_type' => 'dvr',
                    'channels' => 4,
                    'incoming_bandwidth_mbps' => 32,
                    'max_resolution_mp' => 5,
                    'sata_bays' => 1,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 12,
                ],
            ],
            'dvr-8ch' => [
                'specs' => [
                    'signal_type' => 'analog',
                    'recorder_type' => 'dvr',
                    'channels' => 8,
                    'incoming_bandwidth_mbps' => 64,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 1,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 15,
                ],
            ],
            'dvr-16ch' => [
                'brand' => 'Hikvision',
                'model' => 'iDS-7216HUHI-M2/S 16-ch AcuSense DVR',
                'notes' => '16-არხიანი HD-TVI/AHD/CVI DVR ჩამწერი (2 SATA, RAID 1 მხარდაჭერა).',
                'specs' => [
                    'signal_type' => 'analog',
                    'recorder_type' => 'dvr',
                    'channels' => 16,
                    'incoming_bandwidth_mbps' => 128,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 2,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none', 'raid1'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 20,
                ],
            ],
            'dvr-32ch' => [
                'brand' => 'Hikvision',
                'model' => 'DS-7332HQHI-K4 32-ch Turbo HD DVR',
                'notes' => '32-არხიანი ანალოგური DVR/XVR ჩამწერი (4 SATA, RAID 1/5 მხარდაჭერა).',
                'specs' => [
                    'signal_type' => 'analog',
                    'recorder_type' => 'dvr',
                    'channels' => 32,
                    'incoming_bandwidth_mbps' => 256,
                    'max_resolution_mp' => 8,
                    'sata_bays' => 4,
                    'max_hdd_tb' => 10,
                    'raid_levels' => ['none', 'raid1', 'raid5'],
                    'codecs' => ['h264', 'h265', 'h265plus'],
                    'onvif' => false,
                    'power_watts' => 30,
                ],
            ],
            'poe-switch-4' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'poe_ports' => 4,
                    'poe_budget_watts' => 60,
                    'power_watts' => 6,
                ],
            ],
            'poe-switch-8' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'poe_ports' => 8,
                    'poe_budget_watts' => 110,
                    'power_watts' => 8,
                ],
            ],
            'poe-switch-16' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'poe_ports' => 16,
                    'poe_budget_watts' => 230,
                    'power_watts' => 14,
                ],
            ],
            'poe-switch-24' => [
                'specs' => [
                    'signal_type' => 'ip',
                    'poe_ports' => 24,
                    'poe_budget_watts' => 370,
                    'power_watts' => 20,
                ],
            ],
            'analog-psu-12v' => [
                'brand' => 'MeanWell / Hikvision',
                'model' => '12V 10A 8-ch Protected CCTV PSU',
                'notes' => '8-არხიანი 12V DC 10A კვების ბლოკი ანალოგური კამერებისთვის.',
                'specs' => [
                    'signal_type' => 'analog',
                    'channels' => 8,
                    'power_watts' => 120,
                ],
            ],
            'storage' => [
                'specs' => [
                    'signal_type' => 'universal',
                    'max_hdd_tb' => 8,
                    'power_watts' => 7,
                ],
            ],
            'ups-line-interactive-1000va' => [
                'brand' => 'Hikvision / KSTAR',
                'model' => 'DS-UPS1000 EU (1000VA / 600W)',
                'notes' => 'კომპაქტური Line-Interactive UPS შიდა 12V 9Ah ბატარეით (60W → ~60 წთ, 150W → ~15 წთ).',
                'specs' => [
                    'signal_type' => 'universal',
                    'topology' => 'line_interactive',
                    'ups_va' => 1000,
                    'ups_watts' => 600,
                    'battery_wh' => 108,
                    'supports_external_battery' => false,
                ],
            ],
            'ups-line-interactive-2000va' => [
                'brand' => 'Hikvision / KSTAR',
                'model' => 'DS-UPS2000 / 2000VA (1200W)',
                'notes' => 'Line-Interactive UPS შიდა 2×12V 9Ah ბატარეით (მაღალი AC დატვირთვისთვის მოკლე ავტონომიით).',
                'specs' => [
                    'signal_type' => 'universal',
                    'topology' => 'line_interactive',
                    'ups_va' => 2000,
                    'ups_watts' => 1200,
                    'battery_wh' => 216,
                    'supports_external_battery' => false,
                ],
            ],
            'ups-long-runtime-inverter' => [
                'brand' => 'KSTAR / Must / LogicPower',
                'model' => 'On-Line UPS MP 1k S-24V / Pure Sine Inverter (900W)',
                'notes' => 'გრძელვადიანი UPS / Pure Sine ინვერტორი გარე AGM/LiFePO4 აკუმულატორებისთვის (1–24+ საათიანი ავტონომია).',
                'specs' => [
                    'signal_type' => 'universal',
                    'topology' => 'online_external_battery',
                    'ups_va' => 1000,
                    'ups_watts' => 900,
                    'battery_wh' => 0,
                    'supports_external_battery' => true,
                ],
            ],
            'ups-external-battery' => [
                'brand' => 'Leoch / Ritar',
                'model' => 'LP12-40 / 12V 40Ah–100Ah Deep-Cycle AGM',
                'notes' => 'გარე 12V Deep-Cycle AGM/LiFePO4 აკუმულატორი მრავალსაათიანი ავტონომიური მუშაობისთვის.',
                'specs' => [
                    'signal_type' => 'universal',
                    'topology' => 'external_battery',
                    'battery_wh' => 480,
                    'supports_external_battery' => true,
                ],
            ],
            'camera-cable' => [
                'specs' => [
                    'signal_type' => 'ip',
                ],
            ],
            'coaxial-cable' => [
                'brand' => 'MekasKablo / Hikvision',
                'model' => 'RG59 Coaxial + 2×0.5mm Power',
                'notes' => 'კომბინირებული კოაქსიალური + 12V კვების კაბელი ანალოგური HD კამერებისთვის.',
                'specs' => [
                    'signal_type' => 'analog',
                ],
            ],
        ];
    }

    /**
     * Verified product offers & links observed on https://www.intellcom.ge/
     *
     * @return array<int, array{component_key: string, price: float, product_url: string, notes: string}>
     */
    public function verifiedIntellcomOffers(): array
    {
        return [
            [
                'component_key' => 'ip-camera-2mp',
                'price' => 78.84,
                'product_url' => 'https://www.intellcom.ge/en/catalog/51/IP-Cameras/',
                'notes' => 'intellcom.ge ('.self::SOURCE_VERIFIED_DATE.'): HiLook IPC-D121H-C 2.8mm 2MP IP Dome (78.84 ₾).',
            ],
            [
                'component_key' => 'poe-switch-4',
                'price' => 114.93,
                'product_url' => 'https://www.intellcom.ge/en/catalog/147/Switches/',
                'notes' => 'intellcom.ge ('.self::SOURCE_VERIFIED_DATE.'): HiLook NS-0105P-35 4-port PoE სვიჩი (114.93 ₾).',
            ],
            [
                'component_key' => 'poe-switch-16',
                'price' => 532.18,
                'product_url' => 'https://www.intellcom.ge/en/catalog/147/Switches/',
                'notes' => 'intellcom.ge ('.self::SOURCE_VERIFIED_DATE.'): HiLook NS-0318P-130(C) 16-port PoE სვიჩი (532.18 ₾).',
            ],
            [
                'component_key' => 'poe-switch-24',
                'price' => 661.50,
                'product_url' => 'https://www.intellcom.ge/en/catalog/147/Switches/',
                'notes' => 'intellcom.ge ('.self::SOURCE_VERIFIED_DATE.'): HiLook NS-0326P-230(C) 24-port PoE 230W (661.50 ₾).',
            ],
        ];
    }
}
