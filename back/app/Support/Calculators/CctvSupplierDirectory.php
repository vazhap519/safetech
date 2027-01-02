<?php

namespace App\Support\Calculators;

use App\Models\QuoteCatalogItem;

/**
 * Admin-only supplier directory mapping CCTV & power components to verified
 * Georgian distributor product/category links (NeoTech & Intellcom Group).
 *
 * SECURITY: Never expose output of this class on public API endpoints,
 * client-facing quotes, or client PDFs.
 */
final class CctvSupplierDirectory
{
    public const NEOTECH_NAME = 'NeoTech';

    public const INTELLCOM_NAME = 'Intellcom Group';

    /**
     * @return array<int, array{supplier: string, url: string, label: string, price: ?float, currency: ?string, is_preferred: bool}>
     */
    public static function linksForCatalogItem(?QuoteCatalogItem $item, ?string $componentKey = null): array
    {
        $key = trim((string) ($componentKey ?? $item?->component_key ?? ''));
        $linksBySupplier = [];

        if ($item) {
            foreach ($item->supplierOffers as $offer) {
                if (! $offer->supplier?->is_active) {
                    continue;
                }

                $supplierName = trim((string) ($offer->supplier?->name ?? ''));
                if ($supplierName === '') {
                    continue;
                }

                $current = $offer->is_active && (! $offer->valid_until || $offer->valid_until->gte(today()));
                $primaryUrl = $item->supplier_id === $offer->supplier_id ? $item->supplier_url : null;
                $url = trim((string) ($offer->product_url ?: $primaryUrl ?: $offer->supplier->website ?: self::fallbackUrl($supplierName, $key) ?: ''));
                if ($url === '') {
                    continue;
                }

                $linksBySupplier[mb_strtolower($supplierName)] = [
                    'supplier' => $supplierName,
                    'url' => $url,
                    'label' => self::shortSupplierLabel($supplierName),
                    'price' => $current && is_numeric($offer->purchase_price) ? round((float) $offer->purchase_price, 2) : null,
                    'currency' => $offer->currency ?: 'GEL',
                    'is_preferred' => $current && $offer->is_preferred,
                ];
            }

            if (filled($item->supplier_url) && (! $item->supplier_id || $item->supplierRelation?->is_active)) {
                $primaryName = trim((string) ($item->supplierRelation?->name ?: $item->supplier ?: 'მომწოდებელი'));
                $lower = mb_strtolower($primaryName);
                if (! isset($linksBySupplier[$lower])) {
                    $linksBySupplier[$lower] = [
                        'supplier' => $primaryName,
                        'url' => (string) $item->supplier_url,
                        'label' => self::shortSupplierLabel($primaryName),
                        'price' => is_numeric($item->purchase_price) ? round((float) $item->purchase_price, 2) : null,
                        'currency' => $item->currency ?: 'GEL',
                        'is_preferred' => true,
                    ];
                }
            }
        }

        // Always provide curated NeoTech & Intellcom catalog links for recognized SafeTech hardware in admin view.
        if ($key !== '' && self::hasDirectoryLinks($key)) {
            foreach ([self::NEOTECH_NAME, self::INTELLCOM_NAME] as $supplierName) {
                $lower = mb_strtolower($supplierName);
                if (! isset($linksBySupplier[$lower])) {
                    $url = self::fallbackUrl($supplierName, $key);
                    if ($url !== null) {
                        $linksBySupplier[$lower] = [
                            'supplier' => $supplierName,
                            'url' => $url,
                            'label' => self::shortSupplierLabel($supplierName),
                            'price' => null,
                            'currency' => null,
                            'is_preferred' => false,
                        ];
                    }
                }
            }
        }

        return array_values($linksBySupplier);
    }

    public static function linkLabel(array $link): string
    {
        if ($link['price'] === null) {
            return $link['label'];
        }

        $currency = strtoupper(trim((string) ($link['currency'] ?? '')));
        $suffix = $currency === 'GEL' ? '₾' : ($currency === '' ? '' : ' '.$currency);

        return $link['label'].' ('.number_format((float) $link['price'], 2).$suffix.')';
    }

    public static function neotechUrlForKey(string $componentKey): ?string
    {
        return match ($componentKey) {
            'ip-camera-2mp', 'ip-camera-4mp', 'ip-camera-8mp' => 'https://shop.neotech.ge/cctv-ka/category-33/ip-ka/',
            'analog-camera', 'analog-camera-5mp', 'analog-camera-8mp' => 'https://shop.neotech.ge/cctv-ka/category-33/category-39/',
            'nvr-4ch-40mbps', 'nvr-8ch-80mbps', 'nvr-16ch-160mbps', 'nvr-32ch-256mbps', 'nvr-64ch-320mbps' => 'https://shop.neotech.ge/cctv-ka/ka/nvr-ka/',
            'dvr-8ch' => 'https://shop.neotech.ge/cctv-ka/ka/dvr-ka/dvr-hiwatch-ds-h208ua-c-1sata-8ch-ka/',
            'dvr-4ch', 'dvr-16ch', 'dvr-32ch' => 'https://shop.neotech.ge/cctv-ka/ka/dvr-ka/',
            'poe-switch-4', 'poe-switch-8', 'poe-switch-16', 'poe-switch-24', 'network-switch', 'aggregation-switch', 'network-poe-injector' => 'https://shop.neotech.ge/?q=switch&dispatch=products.search',
            'analog-psu-12v', 'lock-psu' => 'https://shop.neotech.ge/cctv-ka/',
            'storage', 'microsd', 'os-ssd-upgrade' => 'https://shop.neotech.ge/?q=HDD&dispatch=products.search',
            'ups-line-interactive-1000va', 'lv-rack-ups', 'network-core-ups', 'barrier-ups', 'network-ups', 'it-workstation-ups' => 'https://shop.neotech.ge/ka-10/ka/hikvision-ups-ds-ups1000-eu-1000-va-600-w/',
            'ups-line-interactive-2000va', 'ups-long-runtime-inverter', 'ups-external-battery', 'lock-battery' => 'https://shop.neotech.ge/ka-10/',
            'camera-cable', 'coaxial-cable', 'low-voltage-cat5e', 'low-voltage-cat6', 'low-voltage-cat6a', 'network-cable', 'cat6', 'lock-cable', 'barrier-power-cable', 'barrier-network-cable' => 'https://shop.neotech.ge/?q=CAT6&dispatch=products.search',
            'cctv-rj45-connectors', 'rj45-connectors', 'network-rj45-connectors', 'rj45', 'barrier-rj45-connectors', 'low-voltage-point', 'network-outlet', 'cat6-patch-cords', 'network-patch-cords', 'patch-lead', 'patch-panel', 'network-patch-panel', 'lv-cable-labeling', 'labels' => 'https://shop.neotech.ge/?q=RJ45&dispatch=products.search',
            'cctv-bnc-dc-connectors' => 'https://shop.neotech.ge/?q=BNC&dispatch=products.search',
            'cctv-junction-box', 'panel-mount', 'monitor-mount' => 'https://shop.neotech.ge/?q=DS-1280ZJ&dispatch=products.search',
            'cctv-poe-surge', 'poe-surge' => 'https://shop.neotech.ge/cctv-ka/',
            'low-voltage-fiber', 'network-fiber-cable', 'fiber-odf-box', 'fiber-sfp-modules', 'fiber-patch-cords', 'network-fiber-sfp', 'network-fiber-patch-cords' => 'https://shop.neotech.ge/?q=SFP&dispatch=products.search',
            'network-rack', 'network-rack-cabinet', 'cabinet', 'rack-accessories' => 'https://shop.neotech.ge/?q=rack&dispatch=products.search',
            'lv-cable-conduit', 'network-cable-conduit', 'conduit', 'barrier-conduit' => 'https://shop.neotech.ge/',
            'access-point', 'network-router', 'router' => 'https://shop.neotech.ge/?q=router&dispatch=products.search',
            'zkteco-bg-m1000', 'zkteco-probg3000', 'hikvision-tmg4b0-3m', 'hikvision-tmg4b0-4m', 'hikvision-tmg4b0-6m', 'hikvision-tmg51x', 'zkteco-e-lprc500', 'zkteco-lprc300', 'hikvision-tcg406-e', 'zkteco-uhf5-pro', 'zkteco-uhf10-pro', 'barrier-foundation', 'loop-detector', 'safety-photocell', 'lpr-network', 'gsm-relay', 'remote-control', 'uhf-tags', 'barrier-boom-rest', 'barrier-warning-light', 'barrier-safety-edge', 'barrier-extra-remotes' => 'https://shop.neotech.ge/?q=barrier&dispatch=products.search',
            'lock-maglock', 'lock-strike', 'lock-bolt', 'lock-mount', 'exit-button', 'exit-touchless', 'emergency-release', 'door-contact', 'door-closer', 'mifare-tags', 'external-reader', 'intercom-rain-shield', 'intercom-door-loop' => 'https://shop.neotech.ge/?q=intercom&dispatch=products.search',
            default => null,
        };
    }

    public static function intellcomUrlForKey(string $componentKey): ?string
    {
        return match ($componentKey) {
            'ip-camera-2mp' => 'https://www.intellcom.ge/en/catalog/51/IP-Cameras/',
            'ip-camera-4mp' => 'https://www.intellcom.ge/en/catalog/51/5MP-IP-Cameras/',
            'ip-camera-8mp' => 'https://www.intellcom.ge/en/catalog/51/8MP-4K-IP-Cameras/',
            'analog-camera', 'analog-camera-5mp', 'analog-camera-8mp', 'dvr-4ch', 'dvr-8ch', 'dvr-16ch', 'dvr-32ch', 'analog-psu-12v', 'coaxial-cable', 'cctv-bnc-dc-connectors', 'cctv-junction-box' => 'https://www.intellcom.ge/en/catalog/10/Security-Systems/',
            'nvr-4ch-40mbps' => 'https://www.intellcom.ge/en/product/02876/1/4-ch-Mini-1U-NVR/',
            'nvr-16ch-160mbps' => 'https://www.intellcom.ge/en/product/03780/1/16-channel-IP-recorder-NVR-2-HDD/',
            'nvr-8ch-80mbps', 'nvr-32ch-256mbps', 'nvr-64ch-320mbps' => 'https://www.intellcom.ge/en/catalog/52/IP-%E1%83%95%E1%83%98%E1%83%93%E1%83%94%E1%83%9D-%E1%83%A9%E1%83%90%E1%83%9B%E1%83%AC%E1%83%94%E1%83%A0%E1%83%94%E1%83%91%E1%83%98-NVR-/',
            'poe-switch-4', 'poe-switch-8', 'poe-switch-16', 'poe-switch-24', 'network-switch', 'aggregation-switch', 'network-poe-injector', 'lpr-network', 'generic-standard-poe-4', 'generic-standard-poe-8', 'generic-standard-poe-16', 'generic-standard-poe-24' => 'https://www.intellcom.ge/en/catalog/147/Switches/',
            'storage', 'microsd', 'os-ssd-upgrade' => 'https://www.intellcom.ge/en/product/03615/1/HDD-10TB-SATA-HDD-Hikvision/',
            'ups-line-interactive-1000va', 'ups-line-interactive-2000va', 'ups-long-runtime-inverter', 'lv-rack-ups', 'network-core-ups', 'barrier-ups', 'network-ups', 'it-workstation-ups', 'lock-psu' => 'https://www.intellcom.ge/en/catalog/9/Energy-Supply/',
            'ups-external-battery', 'lock-battery' => 'https://www.intellcom.ge/en/catalog/20/Batteries/',
            'camera-cable', 'low-voltage-cat5e', 'low-voltage-cat6', 'low-voltage-cat6a', 'network-cable', 'cat6', 'lock-cable', 'barrier-power-cable', 'barrier-network-cable', 'cctv-rj45-connectors', 'rj45-connectors', 'network-rj45-connectors', 'rj45', 'barrier-rj45-connectors', 'low-voltage-point', 'network-outlet', 'cat6-patch-cords', 'network-patch-cords', 'patch-lead', 'patch-panel', 'network-patch-panel', 'lv-cable-labeling', 'labels', 'cctv-poe-surge', 'poe-surge', 'network-rack', 'network-rack-cabinet', 'cabinet', 'rack-accessories', 'lv-cable-conduit', 'network-cable-conduit', 'conduit', 'barrier-conduit' => 'https://www.intellcom.ge/en/catalog/84/LAN-%E1%83%99%E1%83%9D%E1%83%9B%E1%83%9E%E1%83%9D%E1%83%9C%E1%83%94%E1%83%9C%E1%83%A2%E1%83%94%E1%83%91%E1%83%98/',
            'low-voltage-fiber', 'network-fiber-cable', 'fiber-odf-box', 'fiber-sfp-modules', 'fiber-patch-cords', 'network-fiber-sfp', 'network-fiber-patch-cords' => 'https://www.intellcom.ge/en/catalog/83/Fiber-Optic/',
            'access-point', 'network-router', 'router' => 'https://www.intellcom.ge/en/catalog/146/Routers-Access-Points/',
            'zkteco-bg-m1000', 'zkteco-probg3000', 'hikvision-tmg4b0-3m', 'hikvision-tmg4b0-4m', 'hikvision-tmg4b0-6m', 'hikvision-tmg51x', 'zkteco-e-lprc500', 'zkteco-lprc300', 'hikvision-tcg406-e', 'zkteco-uhf5-pro', 'zkteco-uhf10-pro', 'barrier-foundation', 'loop-detector', 'safety-photocell', 'gsm-relay', 'remote-control', 'uhf-tags', 'barrier-boom-rest', 'barrier-warning-light', 'barrier-safety-edge', 'barrier-extra-remotes', 'tvt-td-e2223', 'tvt-td-e2137', 'tvt-te-vd1108', 'tvt-te-vh1104', 'lock-maglock', 'lock-strike', 'lock-bolt', 'lock-mount', 'exit-button', 'exit-touchless', 'emergency-release', 'door-contact', 'door-closer', 'mifare-tags', 'external-reader', 'intercom-rain-shield', 'intercom-door-loop', 'panel-mount', 'monitor-mount' => 'https://www.intellcom.ge/en/catalog/6/Access-Control/',
            default => null,
        };
    }

    private static function fallbackUrl(string $supplierName, string $componentKey): ?string
    {
        $lower = mb_strtolower($supplierName);

        if (str_contains($lower, 'neotech')) {
            return self::neotechUrlForKey($componentKey);
        }

        if (str_contains($lower, 'intellcom')) {
            return self::intellcomUrlForKey($componentKey);
        }

        return null;
    }

    private static function shortSupplierLabel(string $supplierName): string
    {
        $lower = mb_strtolower($supplierName);
        if (str_contains($lower, 'intellcom')) {
            return 'Intellcom';
        }
        if (str_contains($lower, 'neotech')) {
            return 'NeoTech';
        }

        return $supplierName;
    }

    private static function hasDirectoryLinks(string $componentKey): bool
    {
        return self::neotechUrlForKey($componentKey) !== null
            || self::intellcomUrlForKey($componentKey) !== null;
    }
}
