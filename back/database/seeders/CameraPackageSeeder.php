<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsServicePackages;
use Illuminate\Database\Seeder;

/**
 * Seeds ready-made CCTV camera kits (Starter / Economy / Standard 4MP / Premium 4K)
 * linked directly to QuoteCatalogItem rows so updating component sale/purchase
 * prices in Filament automatically recalculates every kit price.
 */
final class CameraPackageSeeder extends Seeder
{
    use SeedsServicePackages;

    public function run(): void
    {
        $this->seedPackages($this->definitions());
    }

    /** @return array<int, array<string, mixed>> */
    public function definitions(): array
    {
        $ipKit = static function (
            string $slug,
            string $tierKa,
            string $tierEn,
            string $tierRu,
            int $count,
            string $cameraKey,
            string $resolutionLabel,
            string $recorderKey,
            string $switchKey,
            int $switchQty,
            int $storageQty,
            int $cableMeters,
            string $useCaseKa,
            string $useCaseEn,
            string $useCaseRu,
            int $sort,
        ): array {
            return [
                'service' => 'security-camera-installation',
                'slug' => $slug,
                'title' => [
                    'ka' => "{$tierKa} — {$count} კამერის კომპლექტი ({$resolutionLabel})",
                    'en' => "{$tierEn} — {$count}-camera kit ({$resolutionLabel})",
                    'ru' => "{$tierRu} — комплект на {$count} камер ({$resolutionLabel})",
                ],
                'description' => [
                    'ka' => "{$count} ცალი {$resolutionLabel} IP / PoE კამერა, თავსებადი NVR, PoE სვიჩი, ვიდეოარქივის დისკი, კაბელირება და პროფესიული მონტაჟი. {$useCaseKa}",
                    'en' => "{$count} {$resolutionLabel} IP / PoE cameras, compatible NVR, PoE switch, surveillance storage, cabling and professional installation. {$useCaseEn}",
                    'ru' => "{$count} IP / PoE камер {$resolutionLabel}, совместимый NVR, PoE-коммутатор, диск для архива, кабель и профессиональный монтаж. {$useCaseRu}",
                ],
                'items' => [
                    [$cameraKey, $count, 'ც'],
                    [$recorderKey, 1, 'ც'],
                    [$switchKey, $switchQty, 'ც'],
                    ['storage', $storageQty, 'ც'],
                    ['camera-cable', $cableMeters, 'მ'],
                    ['camera-installation', $count, 'ც'],
                ],
                'inclusions' => [
                    'installation' => true,
                    'cabling' => true,
                    'transport' => false,
                    'tax' => false,
                ],
                'sort' => $sort,
            ];
        };

        return [
            // --- დამწყები / ეკონომ კამერების კომპლექტები (Starter / Economy) ---
            $ipKit(
                slug: 'cctv-starter-2-camera-package',
                tierKa: 'დამწყები',
                tierEn: 'Starter',
                tierRu: 'Стартовый',
                count: 2,
                cameraKey: 'ip-camera-2mp',
                resolutionLabel: '2MP IP',
                recorderKey: 'nvr-4ch-40mbps',
                switchKey: 'poe-switch-4',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 60,
                useCaseKa: 'იდეალურია ბინის, მცირე ოფისის ან სადარბაზოს საბაზისო კონტროლისთვის.',
                useCaseEn: 'Ideal for apartments, small offices, or entrance monitoring.',
                useCaseRu: 'Идеально подходит для квартиры, небольшого офиса или контроля входа.',
                sort: 10,
            ),
            $ipKit(
                slug: 'cctv-starter-4-camera-package',
                tierKa: 'დამწყები',
                tierEn: 'Starter',
                tierRu: 'Стартовый',
                count: 4,
                cameraKey: 'ip-camera-2mp',
                resolutionLabel: '2MP IP',
                recorderKey: 'nvr-4ch-40mbps',
                switchKey: 'poe-switch-4',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 100,
                useCaseKa: 'გათვლილია კერძო სახლის, ეზოსა და მცირე მაღაზიისთვის.',
                useCaseEn: 'Designed for private homes, yards, and small retail shops.',
                useCaseRu: 'Рассчитан на частный дом, двор и небольшой магазин.',
                sort: 15,
            ),
            [
                'service' => 'security-camera-installation',
                'slug' => 'cctv-analog-4-camera-package',
                'title' => [
                    'ka' => 'ეკონომ — 4 ანალოგური HD კამერის კომპლექტი',
                    'en' => 'Economy — 4 analog HD camera kit',
                    'ru' => 'Эконом — комплект из 4 аналоговых HD-камер',
                ],
                'description' => [
                    'ka' => '4 ცალი ანალოგური HD კამერა, 8-არხიანი DVR/XVR ჩამწერი, ვიდეოარქივის დისკი, კაბელირება და მონტაჟი. ბიუჯეტური გადაწყვეტილება სახლისა და მცირე ობიექტისთვის.',
                    'en' => '4 analog HD cameras, 8-channel DVR/XVR recorder, surveillance hard drive, cabling and installation. Budget-friendly setup for homes and small sites.',
                    'ru' => '4 аналоговые HD-камеры, 8-канальный DVR/XVR, диск видеонаблюдения, кабель и монтаж. Бюджетное решение для дома и небольшого объекта.',
                ],
                'items' => [
                    ['analog-camera', 4, 'ც'],
                    ['dvr-8ch', 1, 'ც'],
                    ['storage', 1, 'ც'],
                    ['camera-cable', 100, 'მ'],
                    ['camera-installation', 4, 'ც'],
                ],
                'inclusions' => [
                    'installation' => true,
                    'cabling' => true,
                    'transport' => false,
                    'tax' => false,
                ],
                'sort' => 18,
            ],

            // --- საშუალო კამერების კომპლექტები (Standard 4MP IP — preserved slugs) ---
            $ipKit(
                slug: 'cctv-2-camera-package',
                tierKa: 'საშუალო',
                tierEn: 'Standard',
                tierRu: 'Стандартный',
                count: 2,
                cameraKey: 'ip-camera-4mp',
                resolutionLabel: '4MP IP',
                recorderKey: 'nvr-4ch-40mbps',
                switchKey: 'poe-switch-4',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 100,
                useCaseKa: 'მკაფიო გამოსახულება მცირე კომერციული სივრცის, სალაროსა და შესასვლელისთვის.',
                useCaseEn: 'Crisp coverage for small commercial spaces, checkout areas, and entrances.',
                useCaseRu: 'Чёткое изображение для небольшого помещения, кассовой зоны и входа.',
                sort: 20,
            ),
            $ipKit(
                slug: 'cctv-4-camera-package',
                tierKa: 'საშუალო',
                tierEn: 'Standard',
                tierRu: 'Стандартный',
                count: 4,
                cameraKey: 'ip-camera-4mp',
                resolutionLabel: '4MP IP',
                recorderKey: 'nvr-4ch-40mbps',
                switchKey: 'poe-switch-4',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 100,
                useCaseKa: 'ყველაზე მოთხოვნადი კომპლექტი კერძო სახლის, ოფისისა და მაღაზიისთვის.',
                useCaseEn: 'Most popular balanced kit for private homes, offices, and shops.',
                useCaseRu: 'Самый востребованный комплект для дома, офиса и магазина.',
                sort: 25,
            ),
            $ipKit(
                slug: 'cctv-8-camera-package',
                tierKa: 'საშუალო',
                tierEn: 'Standard',
                tierRu: 'Стандартный',
                count: 8,
                cameraKey: 'ip-camera-4mp',
                resolutionLabel: '4MP IP',
                recorderKey: 'nvr-8ch-80mbps',
                switchKey: 'poe-switch-8',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 200,
                useCaseKa: 'სრული შიდა და გარე პერიმეტრის კონტროლი ბიზნესისა და დიდი სახლისთვის.',
                useCaseEn: 'Full indoor and perimeter monitoring for businesses and large residences.',
                useCaseRu: 'Полный контроль помещений и периметра для бизнеса и большого дома.',
                sort: 30,
            ),
            $ipKit(
                slug: 'cctv-16-camera-package',
                tierKa: 'საშუალო',
                tierEn: 'Standard',
                tierRu: 'Стандартный',
                count: 16,
                cameraKey: 'ip-camera-4mp',
                resolutionLabel: '4MP IP',
                recorderKey: 'nvr-16ch-160mbps',
                switchKey: 'poe-switch-16',
                switchQty: 1,
                storageQty: 2,
                cableMeters: 400,
                useCaseKa: 'მრავალზონიანი ვიდეომეთვალყურეობა საწყობების, სასტუმროებისა და ოფის-ცენტრებისთვის.',
                useCaseEn: 'Multi-zone surveillance for warehouses, hotels, and office centers.',
                useCaseRu: 'Многозонное видеонаблюдение для складов, гостиниц и бизнес-центров.',
                sort: 35,
            ),

            // --- უმაღლესი კამერების კომპლექტები (Premium 8MP / 4K IP) ---
            $ipKit(
                slug: 'cctv-premium-4-camera-4k-package',
                tierKa: 'უმაღლესი',
                tierEn: 'Premium',
                tierRu: 'Премиум',
                count: 4,
                cameraKey: 'ip-camera-8mp',
                resolutionLabel: '8MP / 4K IP',
                recorderKey: 'nvr-4ch-40mbps',
                switchKey: 'poe-switch-4',
                switchQty: 1,
                storageQty: 1,
                cableMeters: 120,
                useCaseKa: 'უმაღლესი 4K დეტალიზაცია სახის, ავტომობილისა და პერიმეტრის ზუსტი ფიქსაციისთვის.',
                useCaseEn: 'Ultra-sharp 4K detail for high-accuracy perimeter and entrance monitoring.',
                useCaseRu: 'Максимальная детализация 4K для точного контроля входа и периметра.',
                sort: 40,
            ),
            $ipKit(
                slug: 'cctv-premium-8-camera-4k-package',
                tierKa: 'უმაღლესი',
                tierEn: 'Premium',
                tierRu: 'Премиум',
                count: 8,
                cameraKey: 'ip-camera-8mp',
                resolutionLabel: '8MP / 4K IP',
                recorderKey: 'nvr-8ch-80mbps',
                switchKey: 'poe-switch-8',
                switchQty: 1,
                storageQty: 2,
                cableMeters: 250,
                useCaseKa: 'გაფართოებული 4K არქივით კომერციული ობიექტების, შოურუმებისა და სასტუმროებისთვის.',
                useCaseEn: 'Extended 4K archive built for commercial sites, showrooms, and hotels.',
                useCaseRu: 'Расширенный 4K-архив для коммерческих объектов, шоурумов и отелей.',
                sort: 45,
            ),
            $ipKit(
                slug: 'cctv-premium-16-camera-4k-package',
                tierKa: 'უმაღლესი',
                tierEn: 'Premium',
                tierRu: 'Премиум',
                count: 16,
                cameraKey: 'ip-camera-8mp',
                resolutionLabel: '8MP / 4K IP',
                recorderKey: 'nvr-16ch-160mbps',
                switchKey: 'poe-switch-16',
                switchQty: 1,
                storageQty: 3,
                cableMeters: 450,
                useCaseKa: 'მაღალი წარმადობის 4K სისტემა საწყობების, პარკინგებისა და საწარმოებისთვის.',
                useCaseEn: 'High-performance 4K surveillance for warehouses, parking areas, and factories.',
                useCaseRu: 'Высокопроизводительная 4K-система для складов, парковок и производств.',
                sort: 50,
            ),
            $ipKit(
                slug: 'cctv-premium-32-camera-4k-package',
                tierKa: 'უმაღლესი',
                tierEn: 'Premium',
                tierRu: 'Премиум',
                count: 32,
                cameraKey: 'ip-camera-8mp',
                resolutionLabel: '8MP / 4K IP',
                recorderKey: 'nvr-32ch-256mbps',
                switchKey: 'poe-switch-16',
                switchQty: 2,
                storageQty: 4,
                cableMeters: 800,
                useCaseKa: 'მსხვილი ობიექტების, ლოგისტიკური ცენტრებისა და კომპლექსების პროფესიული 4K ინფრასტრუქტურა.',
                useCaseEn: 'Enterprise 4K surveillance infrastructure for logistics hubs and large complexes.',
                useCaseRu: 'Профессиональная 4K-инфраструктура для логистических центров и крупных комплексов.',
                sort: 55,
            ),
        ];
    }
}
