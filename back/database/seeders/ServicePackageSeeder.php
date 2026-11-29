<?php

namespace Database\Seeders;

use App\Models\QuoteCatalogItem;
use App\Models\Service;
use App\Models\ServicePackage;
use Illuminate\Database\Seeder;

final class ServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->packages() as $definition) {
            $service = Service::query()->where('slug', $definition['service'])->first();
            if (! $service) {
                continue;
            }

            $items = collect($definition['items'])->map(function (array $item) use ($service) {
                $catalog = QuoteCatalogItem::query()
                    ->where('service_id', $service->getKey())
                    ->where('component_key', $item[0])
                    ->where('is_active', true)
                    ->first();

                return $catalog ? ['catalog' => $catalog, 'quantity' => $item[1], 'unit' => $item[2] ?? 'ც'] : null;
            })->filter();

            if ($items->isEmpty()) {
                continue;
            }

            $calculatedPrice = round($items->sum(
                fn (array $item): float => $item['catalog']->effectiveSalePrice() * (float) $item['quantity'],
            ), 2);

            $package = ServicePackage::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                [
                    'service_id' => $service->getKey(),
                    'title' => $definition['title']['ka'],
                    'description' => $definition['description']['ka'],
                    'translations' => [
                        'fields' => [
                            'title' => $definition['title'],
                            'description' => $definition['description'],
                            'warranty' => [
                                'ka' => 'გარანტია განისაზღვრება შერჩეული მოწყობილობების მიხედვით.',
                                'en' => 'Warranty depends on the selected equipment.',
                                'ru' => 'Гарантия зависит от выбранного оборудования.',
                            ],
                            'availability' => [
                                'ka' => 'ხელმისაწვდომობა დასტურდება შეთავაზების მომზადებისას.',
                                'en' => 'Availability is confirmed when the quote is prepared.',
                                'ru' => 'Наличие подтверждается при подготовке предложения.',
                            ],
                        ],
                    ],
                    'price_status' => ServicePackage::PRICE_FROM,
                    'display_price' => $calculatedPrice > 0 ? $calculatedPrice : null,
                    'currency' => 'GEL',
                    'inclusions' => $definition['inclusions'],
                    'warranty' => 'გარანტია განისაზღვრება შერჩეული მოწყობილობების მიხედვით.',
                    'availability' => 'ხელმისაწვდომობა დასტურდება შეთავაზების მომზადებისას.',
                    'is_published' => true,
                    'noindex' => false,
                    'sort_order' => $definition['sort'],
                    'seo_title' => $definition['title']['ka'].' | SafeTech',
                    'seo_description' => $definition['description']['ka'],
                ],
            );

            foreach ($items->values() as $position => $item) {
                $package->items()->firstOrCreate(
                    ['quote_catalog_item_id' => $item['catalog']->getKey()],
                    ['quantity' => $item['quantity'], 'unit' => $item['unit'], 'sort_order' => $position + 1],
                );
            }

            $package->refresh()->recalculatePrice();
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function packages(): array
    {
        $camera = fn (int $count, string $recorder, string $switch, int $sort): array => [
            'service' => 'security-camera-installation',
            'slug' => "cctv-{$count}-camera-package",
            'title' => [
                'ka' => "{$count} კამერის ვიდეოსამეთვალყურეო კომპლექტი",
                'en' => "{$count}-camera video surveillance package",
                'ru' => "Комплект видеонаблюдения на {$count} камер",
            ],
            'description' => [
                'ka' => "{$count} ცალი 4MP IP კამერა, თავსებადი NVR, PoE ქსელი, ვიდეოსაცავი და მონტაჟის სამუშაოები. საბოლოო მოცულობა ობიექტის დათვალიერებით ზუსტდება.",
                'en' => "{$count} 4MP IP cameras, a compatible NVR, PoE networking, video storage and installation work. Final scope is confirmed after a site survey.",
                'ru' => "{$count} IP-камер 4MP, совместимый NVR, сеть PoE, видеохранилище и монтаж. Итоговый объём уточняется после осмотра объекта.",
            ],
            'items' => [
                ['ip-camera-4mp', $count], [$recorder, 1], [$switch, 1], ['storage', 1],
                ['camera-cable', max(100, $count * 25), 'მ'], ['camera-installation', $count],
            ],
            'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
            'sort' => $sort,
        ];

        return [
            $camera(2, 'nvr-4ch-40mbps', 'poe-switch-4', 10),
            $camera(4, 'nvr-4ch-40mbps', 'poe-switch-4', 20),
            $camera(8, 'nvr-8ch-80mbps', 'poe-switch-8', 30),
            $camera(16, 'nvr-16ch-160mbps', 'poe-switch-16', 40),
            [
                'service' => 'intercom-access-control-installation', 'slug' => 'video-intercom-package',
                'title' => ['ka' => 'ვიდეოდომოფონის კომპლექტი', 'en' => 'Video intercom package', 'ru' => 'Комплект видеодомофона'],
                'description' => ['ka' => 'გარე ვიდეოპანელი, შიდა მონიტორი, PoE კვება, ქსელური მასალა და მონტაჟი.', 'en' => 'Outdoor video panel, indoor monitor, PoE power, network materials and installation.', 'ru' => 'Вызывная видеопанель, внутренний монитор, питание PoE, сетевые материалы и монтаж.'],
                'items' => [['hikvision-kv6113-wpe1c', 1], ['hikvision-kh6320-wte1', 1], ['generic-standard-poe-4', 1], ['cat6', 30, 'მ'], ['endpoint-installation', 2]],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false], 'sort' => 50,
            ],
            [
                'service' => 'intercom-access-control-installation', 'slug' => 'single-door-access-control-package',
                'title' => ['ka' => 'ერთი კარის დაშვების კონტროლის კომპლექტი', 'en' => 'Single-door access control package', 'ru' => 'Комплект контроля доступа на одну дверь'],
                'description' => ['ka' => 'წამკითხველი, ელექტროსაკეტი, გასასვლელი ღილაკი, კვება და მონტაჟი ერთი კარისთვის.', 'en' => 'Reader, electric lock, exit button, power supply and installation for one door.', 'ru' => 'Считыватель, электрозамок, кнопка выхода, блок питания и монтаж на одну дверь.'],
                'items' => [['external-reader', 1], ['lock-maglock', 1], ['exit-button', 1], ['lock-psu', 1], ['lock-cable', 30, 'მ'], ['door-installation', 1]],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false], 'sort' => 60,
            ],
            [
                'service' => 'barrier-gate-installation', 'slug' => 'barrier-gate-standard-package',
                'title' => ['ka' => 'შლაგბაუმის სტანდარტული კომპლექტი', 'en' => 'Standard barrier gate package', 'ru' => 'Стандартный комплект шлагбаума'],
                'description' => ['ka' => 'შლაგბაუმი, უსაფრთხოების ფოტოცელი, დისტანციური მართვა, საძირკველი და მონტაჟი.', 'en' => 'Barrier gate, safety photocell, remote control, foundation and installation.', 'ru' => 'Шлагбаум, фотоэлемент безопасности, дистанционное управление, фундамент и монтаж.'],
                'items' => [['hikvision-tmg4b0-4m', 1], ['safety-photocell', 1], ['remote-control', 2], ['barrier-foundation', 1], ['installation', 1], ['commissioning', 1]],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => false, 'tax' => false], 'sort' => 70,
            ],
        ];
    }
}
