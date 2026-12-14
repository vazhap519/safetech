<?php

namespace Database\Seeders;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Support\Calculators\CctvSupplierDirectory;
use Illuminate\Database\Seeder;

/**
 * Seeds verified real GEL prices and models from https://shop.neotech.ge/
 * into QuoteCatalogItem and SupplierOffer rows under the NeoTech supplier.
 *
 * Production-safe & strictly non-destructive:
 * - Never overwrites an item that already has a purchase_price or sale_price
 *   entered manually in Filament or uploaded via Excel (CatalogPriceImporter).
 * - Never overwrites an existing NeoTech SupplierOffer once created.
 * - Leaves installation labor, OS licenses, and "Contact us for a price"
 *   items (such as 8TB surveillance HDDs) unpriced so the administrator can
 *   supply their own labor rates and multi-brand Excel price lists.
 */
final class NeotechCatalogPriceSeeder extends Seeder
{
    public const SUPPLIER_NAME = 'NeoTech';

    public const SOURCE_VERIFIED_DATE = '2026-12-11';

    public function run(): void
    {
        $supplier = Supplier::query()->firstOrCreate(
            ['name' => self::SUPPLIER_NAME],
            [
                'phone' => '+995 322 51 88 81',
                'email' => 'sale@neotech.ge',
                'website' => 'https://shop.neotech.ge/',
                'notes' => 'ნეოტექი — თბილისი, ბოხუას ქ. 4 / ბათუმი, ტბეთის ქ. 5. საჯარო საცალო ფასები GEL-ში (ვერიფიცირებულია '.self::SOURCE_VERIFIED_DATE.').',
                'is_active' => true,
            ],
        );

        $services = Service::query()
            ->whereIn('slug', [
                'security-camera-installation',
                'low-voltage-cabling',
                'network-installation-configuration',
                'intercom-access-control-installation',
                'barrier-gate-installation',
            ])
            ->get()
            ->keyBy('slug');

        foreach ($this->kitCatalogItems() as $kit) {
            $service = $services->get($kit['service']);
            if (! $service) {
                continue;
            }

            $kitUrl = CctvSupplierDirectory::neotechUrlForKey($kit['component_key']) ?? 'https://shop.neotech.ge/cctv-ka/';

            $item = QuoteCatalogItem::query()->firstOrCreate(
                [
                    'service_id' => $service->getKey(),
                    'component_key' => $kit['component_key'],
                ],
                [
                    'name' => $kit['name'],
                    'category' => 'kit',
                    'brand' => $kit['brand'],
                    'model' => $kit['model'],
                    'sku' => $kit['sku'],
                    'supplier_id' => $supplier->getKey(),
                    'supplier' => $supplier->name,
                    'supplier_url' => $kitUrl,
                    'purchase_price' => $kit['price'],
                    'currency' => 'GEL',
                    'exchange_rate' => 1,
                    'markup_percentage' => 0,
                    'sale_price' => $kit['price'],
                    'warranty_months' => $kit['warranty_months'],
                    'notes' => $kit['notes'],
                    'is_active' => true,
                ],
            );

            if (blank($item->supplier_url) && ($item->supplier_id === null || $item->supplier_id === $supplier->getKey())) {
                $item->update(['supplier_url' => $kitUrl]);
            }

            $this->seedSupplierOffer($item, $supplier, $kit['price'], $kit['notes'], $kitUrl);
        }

        foreach ($this->componentEntries() as $entry) {
            $service = $services->get($entry['service']);
            if (! $service) {
                continue;
            }

            $item = QuoteCatalogItem::query()
                ->where('service_id', $service->getKey())
                ->where('component_key', $entry['component_key'])
                ->first();

            if (! $item) {
                continue;
            }

            $entryUrl = CctvSupplierDirectory::neotechUrlForKey($entry['component_key']) ?? 'https://shop.neotech.ge/';
            $this->seedSupplierOffer($item, $supplier, $entry['price'], $entry['notes'], $entryUrl);

            if (blank($item->supplier_url) && ($item->supplier_id === null || $item->supplier_id === $supplier->getKey())) {
                $item->update(['supplier_url' => $entryUrl]);
            }

            // Never overwrite administrator-entered or Excel-imported prices.
            if ($item->purchase_price !== null || $item->sale_price !== null) {
                continue;
            }

            $item->update([
                'supplier_id' => $supplier->getKey(),
                'supplier' => $supplier->name,
                'supplier_url' => $entryUrl,
                'brand' => $entry['brand'],
                'model' => $entry['model'],
                'sku' => $entry['sku'],
                'purchase_price' => $entry['price'],
                'currency' => 'GEL',
                'exchange_rate' => 1,
                'markup_percentage' => 0,
                'sale_price' => $entry['price'],
                'warranty_months' => $item->warranty_months ?: $entry['warranty_months'],
                'notes' => $item->notes ?: $entry['notes'],
            ]);
        }
    }

    private function seedSupplierOffer(
        QuoteCatalogItem $item,
        Supplier $supplier,
        float $price,
        string $notes,
        ?string $productUrl = null,
    ): void {
        $offer = SupplierOffer::query()->firstOrCreate(
            [
                'quote_catalog_item_id' => $item->getKey(),
                'supplier_id' => $supplier->getKey(),
            ],
            [
                'product_url' => $productUrl,
                'purchase_price' => $price,
                'currency' => 'GEL',
                'exchange_rate' => 1,
                'minimum_order_quantity' => 1,
                'is_preferred' => $item->supplierOffers()->doesntExist(),
                'is_active' => true,
                'notes' => $notes,
            ],
        );

        if ($productUrl && blank($offer->product_url)) {
            $offer->update(['product_url' => $productUrl]);
        }
    }

    /**
     * Verified in-stock factory ready kits from https://shop.neotech.ge/
     *
     * @return array<int, array<string, mixed>>
     */
    public function kitCatalogItems(): array
    {
        return [
            [
                'service' => 'security-camera-installation',
                'component_key' => 'neotech-kit-hikvision-wifi-2cam-4mp',
                'name' => 'Hikvision 2-კამერიანი 4MP Wi-Fi NVS კომპლექტი (DS-J142I-NKS424W02H)',
                'brand' => 'Hikvision',
                'model' => 'DS-J142I-NKS424W02H',
                'sku' => 'DS-J142I-NKS424W02H',
                'price' => 575.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 1× 4MP PT Turret + 1× 4MP Bullet Wi-Fi კამერა + NVS (microSD 512GB-მდე, ორმხრივი აუდიო).',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'neotech-kit-hikvision-4cam-outdoor',
                'name' => 'Hikvision 4-კამერიანი გარე HD-TVI კომპლექტი (DS-J142I/GEO/7104HQHI-M1/S+4CAM)',
                'brand' => 'Hikvision',
                'model' => 'DS-J142I/GEO/7104HQHI-M1/S+4CAM',
                'sku' => 'DS-J142I-7104HQHI-4CAM',
                'price' => 661.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-არხიანი DVR 7104HQHI-M1/S + 4 გარე HD-TVI კამერა + კვება და კაბელები.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'neotech-kit-hikvision-4cam-hybrid',
                'name' => 'Hikvision 4-კამერიანი შიდა/გარე AcuSense კომპლექტი (iDS-7104HQHI-M1/S+2+2CAM)',
                'brand' => 'Hikvision',
                'model' => 'iDS-7104HQHI-M1/S+2+2CAM',
                'sku' => 'IDS-7104HQHI-2+2CAM',
                'price' => 661.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-არხიანი AcuSense DVR + 2 შიდა + 2 გარე კამერა.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'neotech-kit-hikvision-8cam-hybrid',
                'name' => 'Hikvision 8-კამერიანი შიდა/გარე კომპლექტი (DS-J1421/7108HQHI-K1+4+4CAM)',
                'brand' => 'Hikvision',
                'model' => 'DS-J1421/7108HQHI-K1+4+4CAM',
                'sku' => 'DS-J1421-7108HQHI-4+4CAM',
                'price' => 1062.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-არხიანი DVR 7108HQHI-K1 + 4 შიდა + 4 გარე კამერა.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'neotech-kit-hikvision-8cam-outdoor',
                'name' => 'Hikvision 8-კამერიანი გარე კომპლექტი (DS-J1421/7108HQHI-K1+8CAM)',
                'brand' => 'Hikvision',
                'model' => 'DS-J1421/7108HQHI-K1+8CAM',
                'sku' => 'DS-J1421-7108HQHI-8CAM',
                'price' => 1081.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-არხიანი DVR 7108HQHI-K1 + 8 გარე კამერა.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'neotech-kit-hikvision-ds-kis203t',
                'name' => 'Hikvision ანალოგური ვიდეოდომოფონის კომპლექტი (DS-KIS203T)',
                'brand' => 'Hikvision',
                'model' => 'DS-KIS203T',
                'sku' => 'DS-KIS203T',
                'price' => 391.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 7" მონიტორი DS-KH2220 + გარე პანელი DS-KB2421T-IM + 5მ კაბელი + კვების ადაპტერი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'neotech-kit-hikvision-ds-kis605-pc',
                'name' => 'Hikvision IP PoE ვიდეოდომოფონის კომპლექტი (DS-KIS605-P(C))',
                'brand' => 'Hikvision',
                'model' => 'DS-KIS605-P(C)',
                'sku' => '15380',
                'price' => 608.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 7" სენსორული მონიტორი + 2MP Wi-Fi/PoE გარე პანელი (Hik-Connect მობილური წვდომით).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'neotech-kit-hikvision-ds-kis602b',
                'name' => 'Hikvision მოდულური IP ვიდეოდომოფონის კომპლექტი (DS-KIS602(B))',
                'brand' => 'Hikvision',
                'model' => 'DS-KIS602(B)',
                'sku' => '15460',
                'price' => 1085.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): DS-KD8003-IME1(B)/Surface + DS-KH6320-WTE1 + 4-პორტიანი PoE სვიჩი + 16GB TF ბარათი.',
            ],
        ];
    }

    /**
     * Verified NeoTech component prices mapped to existing SafeTech QuoteCatalogItem keys.
     *
     * @return array<int, array<string, mixed>>
     */
    public function componentEntries(): array
    {
        return [
            // =================================================================
            // 1. ვიდეომეთვალყურეობა (security-camera-installation)
            // =================================================================
            [
                'service' => 'security-camera-installation',
                'component_key' => 'analog-camera',
                'brand' => 'HiWatch',
                'model' => 'DS-T200(B) 2.8mm 2MP HD-TVI',
                'sku' => 'DS-T200(B)',
                'price' => 68.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 2MP HD-TVI Bullet IR20m, გარე მონტაჟი.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'ip-camera-2mp',
                'brand' => 'Hikvision',
                'model' => 'DS-2CD1023G0E-I(C) 2.8mm 2MP IP',
                'sku' => 'DS-2CD1023G0E-I(C)',
                'price' => 151.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 2MP IP PoE Bullet IR30m.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'ip-camera-4mp',
                'brand' => 'Hikvision',
                'model' => 'DS-2CD1043G2-LIU 2.8mm 4MP Smart Hybrid Light',
                'sku' => 'DS-2CD1043G2-LIU',
                'price' => 261.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4MP IP PoE Bullet, ჩაშენებული მიკროფონი, Smart Hybrid Light.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'ip-camera-8mp',
                'brand' => 'Hikvision',
                'model' => 'DS-2CD2086G2-IU(C) 4mm 8MP/4K AcuSense',
                'sku' => 'DS-2CD2086G2-IU(C)',
                'price' => 658.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8MP / 4K IP PoE AcuSense Bullet, მიკროფონი.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'dvr-8ch',
                'brand' => 'HiWatch',
                'model' => 'DS-H208QA(C) 8-ch AcuSense DVR',
                'sku' => 'DS-H208QA(C)',
                'price' => 416.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-არხიანი HD-TVI/AHD/CVI ჩამწერი (AoC).',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'nvr-4ch-40mbps',
                'brand' => 'Hikvision',
                'model' => 'DS-7604NI-Q1(D) 4-ch NVR 40Mbps',
                'sku' => 'DS-7604NI-Q1(D)',
                'price' => 355.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-არხიანი NVR, 1 SATA, 8MP მხარდაჭერა.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'nvr-8ch-80mbps',
                'brand' => 'Hikvision',
                'model' => 'DS-7608NI-Q1(E) 8-ch NVR 80Mbps',
                'sku' => 'DS-7608NI-Q1(E)',
                'price' => 392.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-არხიანი NVR, 1 SATA, 8MP მხარდაჭერა.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'nvr-16ch-160mbps',
                'brand' => 'Hikvision',
                'model' => 'DS-7616NXI-K2(D) 16-ch AcuSense NVR',
                'sku' => 'DS-7616NXI-K2(D)',
                'price' => 746.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 16-არხიანი AcuSense NVR, 160Mbps, 2 SATA.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'nvr-32ch-256mbps',
                'brand' => 'Hikvision',
                'model' => 'DS-7632NXI-K2(D) 32-ch AcuSense NVR',
                'sku' => 'DS-7632NXI-K2(D)',
                'price' => 1086.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 32-არხიანი AcuSense NVR, 256Mbps, 2 SATA.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'poe-switch-4',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0106HP-E 4-port Hi-PoE',
                'sku' => 'DS-3E0106HP-E',
                'price' => 194.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-პორტიანი Hi-PoE სვიჩი + 2 uplink.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'poe-switch-8',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0109P-E/M(B) 8-port PoE',
                'sku' => 'DS-3E0109P-E/M(B)',
                'price' => 180.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-პორტიანი PoE სვიჩი + 1 uplink.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'poe-switch-16',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0318P-E/M(C) 16-port PoE',
                'sku' => 'DS-3E0318P-E/M(C)',
                'price' => 555.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 16-პორტიანი PoE სვიჩი + 2 Gigabit uplink.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'poe-switch-24',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0326P-E/M(C) 24-port PoE',
                'sku' => 'DS-3E0326P-E/M(C)',
                'price' => 757.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი PoE სვიჩი + 2 Gigabit uplink.',
            ],
            [
                'service' => 'security-camera-installation',
                'component_key' => 'camera-cable',
                'brand' => 'MekasKablo',
                'model' => 'CAT6 U/UTP 4x2x23 AWG CU Outdoor PE (11472)',
                'sku' => '18755',
                'price' => 2.23,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): გარე სპილენძის CAT6 კაბელი, ფასი 1 მეტრზე (მინ. შეკვრა 305მ).',
            ],

            // =================================================================
            // 2. სუსტი დენების კაბელირება (low-voltage-cabling)
            // =================================================================
            [
                'service' => 'low-voltage-cabling',
                'component_key' => 'low-voltage-cat6',
                'brand' => 'MekasKablo',
                'model' => 'CAT6 U/UTP HFFR 23 AWG GREY RAL7001',
                'sku' => 'CAT6-HFFR-RAL7001',
                'price' => 1.98,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): შიდა სპილენძის CAT6 HFFR კაბელი, ფასი 1 მეტრზე.',
            ],
            [
                'service' => 'low-voltage-cabling',
                'component_key' => 'network-rack',
                'brand' => 'Finen',
                'model' => 'WM6609 9U 600x600mm Wall Mount Rack',
                'sku' => 'WM6609',
                'price' => 232.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 9U კედლის საკომუნიკაციო კარადა 600×600მმ.',
            ],
            [
                'service' => 'low-voltage-cabling',
                'component_key' => 'patch-panel',
                'brand' => 'Finen',
                'model' => 'Patch Panel Cat.6 FTP 24 ports',
                'sku' => 'FINEN-PP24-CAT6',
                'price' => 167.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი Cat6 FTP პაჩპანელი.',
            ],
            [
                'service' => 'low-voltage-cabling',
                'component_key' => 'rack-accessories',
                'brand' => 'Finen',
                'model' => 'EURO 8-way PDU + 1U Brush Strip + 5-ring Cable Manager',
                'sku' => 'FINEN-RACK-ACC-KIT',
                'price' => 112.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Finen PDU 8-way (65₾) + Brush Strip 1U (24₾) + Cable Manager 5-ring (23₾).',
            ],

            // =================================================================
            // 3. ქსელისა და Wi-Fi მონტაჟი (network-installation-configuration)
            // =================================================================
            [
                'service' => 'network-installation-configuration',
                'component_key' => 'access-point',
                'brand' => 'TP-Link Omada',
                'model' => 'EAP225 AC1350 Dual-Band Ceiling PoE AP',
                'sku' => '18434',
                'price' => 304.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Gigabit Dual-Band PoE Wi-Fi წვდომის წერტილი (Seamless Roaming).',
            ],
            [
                'service' => 'network-installation-configuration',
                'component_key' => 'network-cable',
                'brand' => 'MekasKablo',
                'model' => 'CAT6 U/UTP HFFR 23 AWG GREY RAL7001',
                'sku' => 'CAT6-HFFR-RAL7001',
                'price' => 1.98,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): შიდა სპილენძის CAT6 HFFR კაბელი, ფასი 1 მეტრზე.',
            ],
            [
                'service' => 'network-installation-configuration',
                'component_key' => 'network-switch',
                'brand' => 'Hikvision',
                'model' => 'DS-3E1524-EI 24-port Gigabit Smart Managed',
                'sku' => '12184',
                'price' => 446.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი Gigabit Smart Managed სვიჩი (VLAN / STP / Hik-Partner Pro).',
            ],

            // =================================================================
            // 4. დომოფონები და დაშვების კონტროლი (intercom-access-control-installation)
            // =================================================================
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'hikvision-kh6320-wte1',
                'brand' => 'Hikvision',
                'model' => 'DS-KH6320-WTE1 7" Wi-Fi/PoE Indoor Station',
                'sku' => 'DS-KH6320-WTE1',
                'price' => 457.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 7" სენსორული Wi-Fi/PoE IP მონიტორი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'hikvision-kh6320-le1b',
                'brand' => 'Hikvision',
                'model' => 'DS-KH6320-TE1 7" PoE Indoor Station',
                'sku' => 'DS-KH6320-TE1',
                'price' => 443.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 7" PoE IP მონიტორი (DS-KH6320-TE1 ანალოგი).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'hikvision-kv6113-wpe1c',
                'brand' => 'Hikvision',
                'model' => 'DS-KV6113-WPE1(C) Villa IP Door Station',
                'sku' => 'DS-KV6113-WPE1(C)',
                'price' => 471.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 2MP IP გარე ვიდეოპანელი MIFARE წამკითხველით და Wi-Fi/PoE-ით.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'hikvision-kv8113-wme1c',
                'brand' => 'Hikvision',
                'model' => 'DS-KB8113-IME1(B) Vandal-Proof Metal IP Door Station',
                'sku' => 'DS-KB8113-IME1(B)',
                'price' => 463.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ანტივანდალური მეტალის IP გარე ვიდეოპანელი (IK09, IP65).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'external-reader',
                'brand' => 'Hikvision',
                'model' => 'DS-K1101M MIFARE Wiegand Reader',
                'sku' => '07204',
                'price' => 84.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): გარე MIFARE 13.56MHz Wiegand წამკითხველი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'lock-maglock',
                'brand' => 'Hikvision',
                'model' => 'DS-K4H258S 12V Electromagnetic Lock 280kg',
                'sku' => 'DS-K4H258S',
                'price' => 100.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 12V ელექტრომაგნიტური საკეტი (280კგ).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'lock-mount',
                'brand' => 'Hikvision',
                'model' => 'DS-K4H258-LZ Bracket',
                'sku' => 'DS-K4H258-LZ',
                'price' => 58.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): LZ სამონტაჟო სამაგრი ელექტრომაგნიტური საკეტისთვის.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'lock-strike',
                'brand' => 'CDVI',
                'model' => 'T290SR1024 Electric Strike',
                'sku' => 'T290SR1024',
                'price' => 136.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ელექტროსაკეტი პლანკით (strike).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'lock-bolt',
                'brand' => 'Hikvision',
                'model' => 'DS-K4T100 Electric Drop Bolt',
                'sku' => 'DS-K4T100',
                'price' => 146.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 12V ელექტრორიგელი (drop bolt).',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'door-contact',
                'brand' => 'NeoTech',
                'model' => 'MS-35 Recessed Magnetic Contact',
                'sku' => '06642',
                'price' => 3.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ფარული მაგნიტური კარის კონტაქტი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'exit-button',
                'brand' => 'YLI Electronics',
                'model' => 'ABK-800A Mechanical Exit Button',
                'sku' => 'ABK-800A',
                'price' => 8.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): მექანიკური გასვლის ღილაკი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'exit-touchless',
                'brand' => 'Hikvision',
                'model' => 'DS-K7P04 Exit Button',
                'sku' => 'DS-K7P04',
                'price' => 82.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Hikvision DS-K7P04 გასვლის ღილაკი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'lock-psu',
                'brand' => 'Tend Top',
                'model' => 'TT-D1205 12V 5A Power Supply',
                'sku' => 'TT-D1205',
                'price' => 35.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 12V 5A კვების ბლოკი დახურულ ყუთში.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'mifare-tags',
                'brand' => 'Soyal',
                'model' => 'AR-TAGCI3W50F-MF06 MiFare 13.56MHz Card',
                'sku' => '212202',
                'price' => 2.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): პლასტიკური MIFARE ბარათი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'generic-standard-poe-4',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0106HP-E 4-port Hi-PoE',
                'sku' => 'DS-3E0106HP-E',
                'price' => 194.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-პორტიანი Hi-PoE სვიჩი + 2 uplink.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'generic-standard-poe-8',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0310HP-E 8-port Hi-PoE + 2G',
                'sku' => 'DS-3E0310HP-E',
                'price' => 326.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 8-პორტიანი Hi-PoE სვიჩი + 2 Gigabit uplink.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'generic-standard-poe-16',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0318P-E/M(C) 16-port PoE',
                'sku' => 'DS-3E0318P-E/M(C)',
                'price' => 555.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 16-პორტიანი PoE სვიჩი + 2 Gigabit uplink.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'generic-standard-poe-24',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0326P-E/M(C) 24-port PoE',
                'sku' => 'DS-3E0326P-E/M(C)',
                'price' => 757.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი PoE სვიჩი + 2 Gigabit uplink.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'aggregation-switch',
                'brand' => 'Hikvision',
                'model' => 'DS-3E1524-EI 24-port Gigabit Smart Managed',
                'sku' => '12184',
                'price' => 446.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი Gigabit აგრეგაციის Smart სვიჩი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'cabinet',
                'brand' => 'Finen',
                'model' => 'WM6609 9U 600x600mm Wall Mount Rack',
                'sku' => 'WM6609',
                'price' => 232.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 9U საკომუნიკაციო კარადა.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'patch-panel',
                'brand' => 'Finen',
                'model' => 'Patch Panel Cat.6 FTP 24 ports',
                'sku' => 'FINEN-PP24-CAT6',
                'price' => 167.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 24-პორტიანი Cat6 FTP პაჩპანელი.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'network-ups',
                'brand' => 'Hikvision',
                'model' => 'DS-UPS1000 EU 1000VA / 600W',
                'sku' => 'DS-UPS1000-EU',
                'price' => 248.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 1000VA / 600W Line-Interactive UPS.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'cat6',
                'brand' => 'MekasKablo',
                'model' => 'CAT6 U/UTP HFFR 23 AWG GREY RAL7001',
                'sku' => 'CAT6-HFFR-RAL7001',
                'price' => 1.98,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): შიდა სპილენძის CAT6 კაბელი, ფასი 1 მეტრზე.',
            ],
            [
                'service' => 'intercom-access-control-installation',
                'component_key' => 'router',
                'brand' => 'Hikvision',
                'model' => 'DS-3WR12C AC1200 Dual-Band Router',
                'sku' => 'DS-3WR12C',
                'price' => 98.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Dual-Band Wi-Fi როუტერი.',
            ],

            // =================================================================
            // 5. შლაგბაუმების მონტაჟი (barrier-gate-installation)
            // =================================================================
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'zkteco-bg-m1000',
                'brand' => 'ZKTeco',
                'model' => 'BGM1045L/R (1m–6m Barrier Gate)',
                'sku' => 'BGM1045L/R',
                'price' => 2622.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ZKTeco BGM1045L/R ავტომატური შლაგბაუმი.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'zkteco-probg3000',
                'brand' => 'ZKTeco',
                'model' => 'ProBG3240L/R 4m 3s High-Speed',
                'sku' => 'ProBG3240L/R',
                'price' => 6181.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ZKTeco ProBG3240L/R მაღალსიჩქარიანი შლაგბაუმი.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'hikvision-tmg4b0-3m',
                'brand' => 'Hikvision',
                'model' => 'DS-TMG320 LR + DS-TMG001-3D (2.6–4m Boom)',
                'sku' => 'DS-TMG320-LR-KIT',
                'price' => 1431.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): კორპუსი DS-TMG320 LR (1,169₾) + ისარი DS-TMG001-3D 2.6–4მ (262₾).',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'hikvision-tmg4b0-4m',
                'brand' => 'Hikvision',
                'model' => 'DS-TMG4B0-RA 4~6m Telescopic',
                'sku' => 'DS-TMG4B0-RA',
                'price' => 2611.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Hikvision DS-TMG4B0-RA ტელესკოპური შლაგბაუმი (4–6მ).',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'hikvision-tmg4b0-6m',
                'brand' => 'Hikvision',
                'model' => 'DS-TMG4B0-RA (6m Round Boom)',
                'sku' => 'DS-TMG4B0-RA-6M',
                'price' => 3101.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Hikvision DS-TMG4B0-RA 6მ მრგვალი ისრით.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'hikvision-tcg406-e',
                'brand' => 'Hikvision',
                'model' => 'DS-TCG204-E1(I)/3106 2MP ANPR',
                'sku' => 'DS-TCG204-E1(I)/3106',
                'price' => 1511.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): Hikvision 2MP ANPR სანომრე ნიშნების ამომცნობი კამერა.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'safety-photocell',
                'brand' => 'NeoTech',
                'model' => 'AR0109 IR Safety Photocell Pair',
                'sku' => 'AR0109',
                'price' => 70.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): ინფრაწითელი უსაფრთხოების ფოტოცელი AR0109.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'remote-control',
                'brand' => 'GSN',
                'model' => 'TxRC-09 (500f) Radio Remote',
                'sku' => 'TxRC-09',
                'price' => 59.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): დისტანციური მართვის რადიო-პულტი.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'lpr-network',
                'brand' => 'Hikvision',
                'model' => 'DS-3E0106HP-E 4-port Hi-PoE',
                'sku' => 'DS-3E0106HP-E',
                'price' => 194.00,
                'warranty_months' => 24,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 4-პორტიანი Hi-PoE სვიჩი LPR კამერისთვის.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'barrier-ups',
                'brand' => 'Hikvision',
                'model' => 'DS-UPS1000 EU 1000VA / 600W',
                'sku' => 'DS-UPS1000-EU',
                'price' => 248.00,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): 1000VA / 600W Line-Interactive UPS.',
            ],
            [
                'service' => 'barrier-gate-installation',
                'component_key' => 'barrier-network-cable',
                'brand' => 'MekasKablo',
                'model' => 'CAT6 U/UTP 4x2x23 AWG CU Outdoor PE (11472)',
                'sku' => '18755',
                'price' => 2.23,
                'warranty_months' => 12,
                'notes' => 'shop.neotech.ge ('.self::SOURCE_VERIFIED_DATE.'): გარე სპილენძის CAT6 კაბელი, ფასი 1 მეტრზე.',
            ],
        ];
    }
}
