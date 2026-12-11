<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsServicePackages;
use Illuminate\Database\Seeder;

/**
 * Seeds verified in-stock Hikvision ready-made equipment kits from
 * https://shop.neotech.ge/ (5 CCTV kits + 3 video intercom kits).
 *
 * Each kit links directly to its corresponding `neotech-kit-*` QuoteCatalogItem
 * so prices appear immediately on `/packages` and stay synced automatically
 * whenever updated in Filament or via Excel import.
 */
final class NeotechKitPackageSeeder extends Seeder
{
    use SeedsServicePackages;

    public function run(): void
    {
        $this->seedPackages($this->definitions());
    }

    /** @return array<int, array<string, mixed>> */
    public function definitions(): array
    {
        $equipmentOnly = [
            'installation' => false,
            'cabling' => false,
            'transport' => false,
            'tax' => false,
        ];

        $warranty24 = [
            'ka' => 'ოფიციალური გარანტია 24 თვე (მონტაჟი და მყარი დისკი დაემატება სურვილისამებრ).',
            'en' => '24-month official equipment warranty (installation and HDD optional).',
            'ru' => 'Официальная гарантия 24 месяца (монтаж и жёсткий диск опционально).',
        ];

        $warranty12 = [
            'ka' => 'ოფიციალური გარანტია 12 თვე (მონტაჟი დაემატება სურვილისამებრ).',
            'en' => '12-month official equipment warranty (installation optional).',
            'ru' => 'Официальная гарантия 12 месяцев (монтаж опционально).',
        ];

        $availability = [
            'ka' => 'მარაგშია (მომწოდებელი: NeoTech). ფასში შედის აპარატურის სრული ქარხნული კომპლექტი.',
            'en' => 'In stock (supplier: NeoTech). Price covers the complete factory equipment kit.',
            'ru' => 'В наличии (поставщик: NeoTech). В цену входит полный заводской комплект оборудования.',
        ];

        return [
            // =================================================================
            // CCTV Factory Ready Kits (shop.neotech.ge)
            // =================================================================
            [
                'service' => 'security-camera-installation',
                'slug' => 'hikvision-wifi-2cam-4mp-nvs-kit',
                'title' => [
                    'ka' => 'დამწყები — Hikvision 2-კამერიანი 4MP Wi-Fi კომპლექტი (DS-J142I-NKS424W02H)',
                    'en' => 'Starter — Hikvision 2-camera 4MP Wi-Fi NVS kit (DS-J142I-NKS424W02H)',
                    'ru' => 'Стартовый — Комплект Hikvision Wi-Fi 4MP на 2 камеры (DS-J142I-NKS424W02H)',
                ],
                'description' => [
                    'ka' => 'ქარხნული უკაბელო კომპლექტი: 1× 4MP PT Turret + 1× 4MP Bullet Wi-Fi კამერა (ორმხრივი აუდიო, Smart IR/თეთრი განათება) და NVS ჩამწერი 512GB-მდე microSD მხარდაჭერით. მართვა Hik-Connect აპლიკაციით.',
                    'en' => 'Factory wireless kit: 1× 4MP PT turret + 1× 4MP bullet Wi-Fi camera with two-way audio, Smart IR/white light, and NVS receiver supporting up to 512GB microSD via Hik-Connect.',
                    'ru' => 'Заводской беспроводной комплект: 1× 4MP PT Turret + 1× 4MP Bullet Wi-Fi камера с двусторонним аудио и NVS до 512ГБ microSD. Управление через Hik-Connect.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-wifi-2cam-4mp', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty12,
                'availability' => $availability,
                'sort' => 5,
            ],
            [
                'service' => 'security-camera-installation',
                'slug' => 'hikvision-4cam-outdoor-hdtvi-kit',
                'title' => [
                    'ka' => 'ეკონომ — Hikvision 4 გარე კამერის კომპლექტი (7104HQHI-M1/S + 4 CAM)',
                    'en' => 'Economy — Hikvision 4 outdoor camera kit (7104HQHI-M1/S + 4 CAM)',
                    'ru' => 'Эконом — Комплект Hikvision на 4 уличные камеры (7104HQHI-M1/S + 4 CAM)',
                ],
                'description' => [
                    'ka' => 'ქარხნული კომპლექტი DS-J142I/GEO/7104HQHI-M1/S+4CAM: 4-არხიანი DVR ჩამწერი და 4 გარე HD-TVI კამერა საბაზისო კაბელებითა და კვებით. იდეალურია სახლის, ეზოსა და მცირე მაღაზიისთვის.',
                    'en' => 'Factory bundle DS-J142I/GEO/7104HQHI-M1/S+4CAM: 4-channel DVR recorder with 4 outdoor HD-TVI cameras, standard cabling and power. Built for homes, yards and small shops.',
                    'ru' => 'Заводской комплект DS-J142I/GEO/7104HQHI-M1/S+4CAM: 4-канальный DVR и 4 уличные HD-TVI камеры с кабелями и питанием. Для дома, двора и небольшого магазина.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-4cam-outdoor', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty24,
                'availability' => $availability,
                'sort' => 6,
            ],
            [
                'service' => 'security-camera-installation',
                'slug' => 'hikvision-4cam-hybrid-acusense-kit',
                'title' => [
                    'ka' => 'ეკონომ — Hikvision 4 კამერის შიდა/გარე AcuSense კომპლექტი (2+2 CAM)',
                    'en' => 'Economy — Hikvision 4-camera indoor/outdoor AcuSense kit (2+2 CAM)',
                    'ru' => 'Эконом — Комплект Hikvision AcuSense 4 камеры (2 внутр. + 2 уличн.)',
                ],
                'description' => [
                    'ka' => 'ქარხნული კომპლექტი iDS-7104HQHI-M1/S+2+2CAM: 4-არხიანი AcuSense DVR ჩამწერი, 2 შიდა და 2 გარე HD-TVI კამერა. ოპტიმალურია ოფისის, აფთიაქისა და საცალო ობიექტისთვის.',
                    'en' => 'Factory bundle iDS-7104HQHI-M1/S+2+2CAM: 4-channel AcuSense DVR recorder with 2 indoor and 2 outdoor HD-TVI cameras for offices and retail spaces.',
                    'ru' => 'Заводской комплект iDS-7104HQHI-M1/S+2+2CAM: 4-канальный AcuSense DVR, 2 внутренние и 2 уличные камеры для офиса и розничной точки.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-4cam-hybrid', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty24,
                'availability' => $availability,
                'sort' => 7,
            ],
            [
                'service' => 'security-camera-installation',
                'slug' => 'hikvision-8cam-hybrid-hdtvi-kit',
                'title' => [
                    'ka' => 'საშუალო — Hikvision 8 კამერის შიდა/გარე კომპლექტი (7108HQHI-K1 + 4+4 CAM)',
                    'en' => 'Standard — Hikvision 8-camera indoor/outdoor kit (7108HQHI-K1 + 4+4 CAM)',
                    'ru' => 'Стандартный — Комплект Hikvision на 8 камер (4 внутр. + 4 уличн.)',
                ],
                'description' => [
                    'ka' => 'ქარხნული კომპლექტი DS-J1421/7108HQHI-K1+4+4CAM: 8-არხიანი DVR ჩამწერი, 4 შიდა და 4 გარე HD-TVI კამერა. განკუთვნილია მაღაზიების, კაფეების, ოფისებისა და დიდი სახლებისთვის.',
                    'en' => 'Factory bundle DS-J1421/7108HQHI-K1+4+4CAM: 8-channel DVR recorder with 4 indoor and 4 outdoor HD-TVI cameras for shops, cafes, offices and large homes.',
                    'ru' => 'Заводской комплект DS-J1421/7108HQHI-K1+4+4CAM: 8-канальный DVR, 4 внутренние и 4 уличные камеры для магазинов, кафе, офисов и частных домов.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-8cam-hybrid', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty24,
                'availability' => $availability,
                'sort' => 8,
            ],
            [
                'service' => 'security-camera-installation',
                'slug' => 'hikvision-8cam-outdoor-hdtvi-kit',
                'title' => [
                    'ka' => 'საშუალო — Hikvision 8 გარე კამერის კომპლექტი (7108HQHI-K1 + 8 CAM)',
                    'en' => 'Standard — Hikvision 8 outdoor camera kit (7108HQHI-K1 + 8 CAM)',
                    'ru' => 'Стандартный — Комплект Hikvision на 8 уличных камер (7108HQHI-K1 + 8 CAM)',
                ],
                'description' => [
                    'ka' => 'ქარხნული კომპლექტი DS-J1421/7108HQHI-K1+8CAM: 8-არხიანი DVR ჩამწერი და 8 გარე HD-TVI კამერა პერიმეტრის, საწყობის, ავტოსადგომისა და ეზოს სრული კონტროლისთვის.',
                    'en' => 'Factory bundle DS-J1421/7108HQHI-K1+8CAM: 8-channel DVR recorder and 8 outdoor HD-TVI cameras for full perimeter, warehouse and parking monitoring.',
                    'ru' => 'Заводской комплект DS-J1421/7108HQHI-K1+8CAM: 8-канальный DVR и 8 уличных камер для контроля периметра, склада и парковки.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-8cam-outdoor', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty24,
                'availability' => $availability,
                'sort' => 9,
            ],

            // =================================================================
            // Video Intercom Factory Ready Kits (shop.neotech.ge)
            // =================================================================
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'hikvision-ds-kis203t-analog-intercom-kit',
                'title' => [
                    'ka' => 'დამწყები — Hikvision ანალოგური ვიდეოდომოფონის კომპლექტი (DS-KIS203T)',
                    'en' => 'Starter — Hikvision analog video intercom kit (DS-KIS203T)',
                    'ru' => 'Стартовый — Аналоговый комплект видеодомофона Hikvision (DS-KIS203T)',
                ],
                'description' => [
                    'ka' => 'ქარხნული 4-სადენიანი ვიდეოდომოფონის კომპლექტი: 7" ფერადი მონიტორი DS-KH2220, წყალგაუმტარი გარე პანელი DS-KB2421T-IM, 5მ კაბელი და კვების ადაპტერი.',
                    'en' => 'Factory 4-wire video intercom kit: 7" color monitor DS-KH2220, weatherproof outdoor door station DS-KB2421T-IM, 5m cable and power adapter.',
                    'ru' => 'Заводской 4-проводной комплект: 7" цветной монитор DS-KH2220, влагозащищённая вызывная панель DS-KB2421T-IM, кабель 5м и адаптер питания.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-ds-kis203t', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty12,
                'availability' => $availability,
                'sort' => 305,
            ],
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'hikvision-ds-kis605-pc-ip-intercom-kit',
                'title' => [
                    'ka' => 'საშუალო — Hikvision IP PoE ვიდეოდომოფონის კომპლექტი (DS-KIS605-P(C))',
                    'en' => 'Standard — Hikvision IP PoE video intercom kit (DS-KIS605-P(C))',
                    'ru' => 'Стандартный — IP PoE комплект видеодомофона Hikvision (DS-KIS605-P(C))',
                ],
                'description' => [
                    'ka' => 'ქარხნული IP PoE კომპლექტი: 7" სენსორული TFT მონიტორი (1024×600), 2MP HD Wi-Fi/PoE გარე ვიდეოპანელი (IP65, True WDR), Hik-Connect მობილური ზარის მიღება და კარის გახსნა.',
                    'en' => 'Factory IP PoE bundle: 7" capacitive touch monitor (1024×600), 2MP HD Wi-Fi/PoE villa door station (IP65, True WDR), and Hik-Connect mobile call & unlock.',
                    'ru' => 'Заводской IP PoE комплект: 7" сенсорный монитор (1024×600), 2MP Wi-Fi/PoE вызывная панель (IP65, True WDR) и мобильный доступ Hik-Connect.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-ds-kis605-pc', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty12,
                'availability' => $availability,
                'sort' => 306,
            ],
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'hikvision-ds-kis602b-modular-ip-intercom-kit',
                'title' => [
                    'ka' => 'უმაღლესი — Hikvision მოდულური IP ვიდეოდომოფონის კომპლექტი (DS-KIS602(B))',
                    'en' => 'Premium — Hikvision modular IP video intercom kit (DS-KIS602(B))',
                    'ru' => 'Премиум — Модульный IP-комплект видеодомофона Hikvision (DS-KIS602(B))',
                ],
                'description' => [
                    'ka' => 'პრემიუმ ქარხნული კომპლექტი: მოდულური გარე პანელი DS-KD8003-IME1(B)/Surface, 7" Wi-Fi/PoE მონიტორი DS-KH6320-WTE1, 4-პორტიანი PoE სვიჩი, 16GB TF ბარათი და კვების ადაპტერი.',
                    'en' => 'Premium factory bundle: modular door station DS-KD8003-IME1(B)/Surface, 7" Wi-Fi/PoE monitor DS-KH6320-WTE1, 4-port PoE switch, 16GB TF card and power adapter.',
                    'ru' => 'Премиум заводской комплект: модульная панель DS-KD8003-IME1(B)/Surface, 7" Wi-Fi/PoE монитор DS-KH6320-WTE1, 4-портовый PoE-коммутатор, карта 16ГБ и адаптер.',
                ],
                'items' => [
                    ['neotech-kit-hikvision-ds-kis602b', 1, 'ც'],
                ],
                'inclusions' => $equipmentOnly,
                'warranty' => $warranty12,
                'availability' => $availability,
                'sort' => 307,
            ],
        ];
    }
}
