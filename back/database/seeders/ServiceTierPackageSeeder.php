<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsServicePackages;
use Illuminate\Database\Seeder;

/**
 * Seeds Starter (დამწყები), Standard (საშუალო), and Premium (უმაღლესი)
 * ready-made service packages for every non-CCTV canonical SafeTech service.
 */
final class ServiceTierPackageSeeder extends Seeder
{
    use SeedsServicePackages;

    public function run(): void
    {
        $this->seedPackages($this->definitions());
    }

    /** @return array<int, array<string, mixed>> */
    public function definitions(): array
    {
        return [
            // =================================================================
            // 1. სუსტი დენების კაბელირება და რეკების აწყობა (low-voltage-cabling)
            // =================================================================
            [
                'service' => 'low-voltage-cabling',
                'slug' => 'low-voltage-starter-package',
                'title' => [
                    'ka' => 'დამწყები — სუსტი დენების კაბელირება (8 წერტილამდე)',
                    'en' => 'Starter — Low-voltage cabling (up to 8 points)',
                    'ru' => 'Стартовый — Слаботочная кабельная сеть (до 8 точек)',
                ],
                'description' => [
                    'ka' => 'CAT6 სპილენძის კაბელირება, 8 წერტილის როზეტი/Keystone, მონტაჟი და ხაზების ტესტირება მცირე ოფისისთვის ან სახლისთვის.',
                    'en' => 'CAT6 copper cabling, 8 Keystone outlets, installation and line testing for small offices or homes.',
                    'ru' => 'Медный кабель CAT6, 8 точек Keystone, монтаж и тестирование линий для небольшого офиса или дома.',
                ],
                'items' => [
                    ['low-voltage-cat6', 150, 'მ'],
                    ['low-voltage-point', 8, 'ც'],
                    ['low-voltage-installation', 8, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 110,
            ],
            [
                'service' => 'low-voltage-cabling',
                'slug' => 'low-voltage-standard-package',
                'title' => [
                    'ka' => 'საშუალო — კაბელირება და ქსელური კარადა (24 წერტილამდე)',
                    'en' => 'Standard — Structured cabling & rack (up to 24 points)',
                    'ru' => 'Стандартный — Кабелирование и шкаф (до 24 точек)',
                ],
                'description' => [
                    'ka' => '24 წერტილამდე CAT6 კაბელირება, ქსელური კარადა, 24-პორტიანი Patch Panel, ორგანიზატორები, მარკირება და სრული ტესტირება.',
                    'en' => 'Up to 24 CAT6 points, network rack, 24-port patch panel, cable managers, labeling and full testing.',
                    'ru' => 'До 24 точек CAT6, сетевой шкаф, патч-панель на 24 порта, организаторы, маркировка и полное тестирование.',
                ],
                'items' => [
                    ['low-voltage-cat6', 450, 'მ'],
                    ['low-voltage-point', 24, 'ც'],
                    ['network-rack', 1, 'ც'],
                    ['patch-panel', 1, 'ც'],
                    ['rack-accessories', 1, 'ც'],
                    ['low-voltage-installation', 24, 'ც'],
                    ['rack-installation', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 120,
            ],
            [
                'service' => 'low-voltage-cabling',
                'slug' => 'low-voltage-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — სრული სტრუქტურული კაბელირება და სერვერული რეკი (48 წერტილი)',
                    'en' => 'Premium — Full structured cabling & server rack (48 points)',
                    'ru' => 'Премиум — Полная СКС и серверный шкаф (48 точек)',
                ],
                'description' => [
                    'ka' => '48 წერტილის CAT6 სტრუქტურული ქსელი, სერვერული კარადა, 2× 24-პორტიანი Patch Panel, კაბელ-მენეჯმენტი, სერტიფიცირებული ტესტირება და დოკუმენტაცია.',
                    'en' => '48-point CAT6 structured cabling, server rack, 2× 24-port patch panels, cable management, testing and documentation.',
                    'ru' => 'СКС CAT6 на 48 точек, серверный шкаф, 2× патч-панели на 24 порта, кабель-менеджмент, тестирование и маркировка.',
                ],
                'items' => [
                    ['low-voltage-cat6', 900, 'მ'],
                    ['low-voltage-point', 48, 'ც'],
                    ['network-rack', 1, 'ც'],
                    ['patch-panel', 2, 'ც'],
                    ['rack-accessories', 2, 'ც'],
                    ['low-voltage-installation', 48, 'ც'],
                    ['rack-installation', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => true, 'tax' => false],
                'sort' => 130,
            ],

            // =================================================================
            // 2. ქსელისა და Wi-Fi მონტაჟი (network-installation-configuration)
            // =================================================================
            [
                'service' => 'network-installation-configuration',
                'slug' => 'network-starter-package',
                'title' => [
                    'ka' => 'დამწყები — მცირე ოფისის ან სახლის ქსელი და Wi-Fi',
                    'en' => 'Starter — Home or small office network & Wi-Fi',
                    'ru' => 'Стартовый — Сеть и Wi-Fi для дома или малого офиса',
                ],
                'description' => [
                    'ka' => '4 ქსელური წერტილი, 1 პროფესიული Wi-Fi წვდომის წერტილი, CAT6 კაბელირება და ქსელის სტაბილური გამართვა.',
                    'en' => '4 LAN points, 1 business-grade Wi-Fi access point, CAT6 cabling and stable network setup.',
                    'ru' => '4 сетевые точки, 1 точка доступа Wi-Fi, кабель CAT6 и стабильная настройка сети.',
                ],
                'items' => [
                    ['network-cable', 100, 'მ'],
                    ['network-outlet', 4, 'ც'],
                    ['access-point', 1, 'ც'],
                    ['network-labor', 4, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 210,
            ],
            [
                'service' => 'network-installation-configuration',
                'slug' => 'network-standard-package',
                'title' => [
                    'ka' => 'საშუალო — ოფისის მართვადი ქსელი და ერთიანი Wi-Fi (12 წერტილი)',
                    'en' => 'Standard — Managed office network & seamless Wi-Fi (12 points)',
                    'ru' => 'Стандартный — Управляемая офисная сеть и единый Wi-Fi (12 точек)',
                ],
                'description' => [
                    'ka' => '12 ქსელური წერტილი, 3 Wi-Fi Access Point უწყვეტი როუმინგით, მართვადი სვიჩი (VLAN/სტუმრის ქსელი), კაბელირება და გამართვა.',
                    'en' => '12 LAN points, 3 seamless-roaming Wi-Fi access points, managed switch (VLAN/guest Wi-Fi), cabling and configuration.',
                    'ru' => '12 сетевых точек, 3 точки доступа Wi-Fi с роумингом, управляемый коммутатор (VLAN/гостевой Wi-Fi), монтаж и настройка.',
                ],
                'items' => [
                    ['network-cable', 300, 'მ'],
                    ['network-outlet', 12, 'ც'],
                    ['access-point', 3, 'ც'],
                    ['network-switch', 1, 'ც'],
                    ['network-labor', 12, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 220,
            ],
            [
                'service' => 'network-installation-configuration',
                'slug' => 'network-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — კორპორატიული ქსელი და სრული Wi-Fi დაფარვა (24 წერტილი)',
                    'en' => 'Premium — Enterprise network & full-site Wi-Fi coverage (24 points)',
                    'ru' => 'Премиум — Корпоративная сеть и полное покрытие Wi-Fi (24 точки)',
                ],
                'description' => [
                    'ka' => '24 ქსელური წერტილი, 6 Wi-Fi Access Point, 2 მართვადი სვიჩი, VLAN სეგმენტაცია, უსაფრთხოების წესები და სრული მონტაჟი.',
                    'en' => '24 LAN points, 6 Wi-Fi access points, 2 managed switches, VLAN segmentation, security policies and full installation.',
                    'ru' => '24 сетевые точки, 6 точек доступа Wi-Fi, 2 управляемых коммутатора, сегментация VLAN, настройка безопасности и монтаж.',
                ],
                'items' => [
                    ['network-cable', 600, 'მ'],
                    ['network-outlet', 24, 'ც'],
                    ['access-point', 6, 'ც'],
                    ['network-switch', 2, 'ც'],
                    ['network-labor', 24, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => true, 'tax' => false],
                'sort' => 230,
            ],

            // =================================================================
            // 3. დომოფონები და დაშვების კონტროლი (intercom-access-control-installation)
            // =================================================================
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'single-door-access-control-package',
                'title' => [
                    'ka' => 'დამწყები — 1 კარის დაშვების კონტროლის კომპლექტი',
                    'en' => 'Starter — Single-door access control package',
                    'ru' => 'Стартовый — Комплект контроля доступа на одну дверь',
                ],
                'description' => [
                    'ka' => 'გარე MIFARE წამკითხველი, ელექტრომაგნიტური საკეტი, გასვლის ღილაკი, კვების ბლოკი, ბარათები და მონტაჟი ერთი კარისთვის.',
                    'en' => 'External MIFARE reader, electromagnetic lock, exit button, power supply, tags and installation for one door.',
                    'ru' => 'Внешний считыватель MIFARE, электромагнитный замок, кнопка выхода, блок питания, карты и монтаж на одну дверь.',
                ],
                'items' => [
                    ['external-reader', 1, 'ც'],
                    ['lock-maglock', 1, 'ც'],
                    ['lock-mount', 1, 'ც'],
                    ['exit-button', 1, 'ც'],
                    ['lock-psu', 1, 'ც'],
                    ['mifare-tags', 10, 'ც'],
                    ['lock-cable', 30, 'მ'],
                    ['door-installation', 1, 'ც'],
                    ['commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 310,
            ],
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'video-intercom-package',
                'title' => [
                    'ka' => 'საშუალო — IP ვიდეოდომოფონისა და კარის მართვის კომპლექტი',
                    'en' => 'Standard — IP video intercom & door control package',
                    'ru' => 'Стандартный — Комплект IP-видеодомофона и управления дверью',
                ],
                'description' => [
                    'ka' => 'Hikvision IP გარე ვიდეოპანელი, 7" შიდა მონიტორი, PoE სვიჩი, ელექტროსაკეტი, კვება, კაბელირება და სრული კონფიგურაცია მობილური წვდომით.',
                    'en' => 'Hikvision IP outdoor video panel, 7" indoor monitor, PoE switch, electric lock, power, cabling and setup with mobile access.',
                    'ru' => 'Вызывная IP-панель Hikvision, 7" внутренний монитор, PoE-коммутатор, замок, питание, кабель и настройка мобильного доступа.',
                ],
                'items' => [
                    ['hikvision-kv6113-wpe1c', 1, 'ც'],
                    ['hikvision-kh6320-wte1', 1, 'ც'],
                    ['generic-standard-poe-4', 1, 'ც'],
                    ['lock-maglock', 1, 'ც'],
                    ['lock-mount', 1, 'ც'],
                    ['exit-button', 1, 'ც'],
                    ['lock-psu', 1, 'ც'],
                    ['mifare-tags', 15, 'ც'],
                    ['cat6', 30, 'მ'],
                    ['lock-cable', 25, 'მ'],
                    ['endpoint-installation', 2, 'ც'],
                    ['door-installation', 1, 'ც'],
                    ['commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 320,
            ],
            [
                'service' => 'intercom-access-control-installation',
                'slug' => 'access-intercom-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — 2 შესასვლელის IP ვიდეოდომოფონი, დაშვება და სარეზერვო კვება',
                    'en' => 'Premium — Dual-entrance IP video intercom, access control & backup power',
                    'ru' => 'Премиум — IP-видеодомофон на 2 входа, СКУД и резервное питание',
                ],
                'description' => [
                    'ka' => '2 მეტალის IP ვიდეოპანელი, 2 მონიტორი, 8-პორტიანი PoE სვიჩი, 2 ელექტროსაკეტი, უკონტაქტო ღილაკები, დამხურავები, აკუმულატორები, 50 ბარათი და მონტაჟი.',
                    'en' => '2 metal IP video panels, 2 monitors, 8-port PoE switch, 2 electric locks, touchless exit buttons, door closers, backup batteries, 50 tags and installation.',
                    'ru' => '2 металлические IP-панели, 2 монитора, 8-портовый PoE, 2 замка, бесконтактные кнопки, доводчики, АКБ, 50 карт и монтаж.',
                ],
                'items' => [
                    ['hikvision-kv8113-wme1c', 2, 'ც'],
                    ['hikvision-kh6320-wte1', 2, 'ც'],
                    ['generic-standard-poe-8', 1, 'ც'],
                    ['lock-maglock', 2, 'ც'],
                    ['lock-mount', 2, 'ც'],
                    ['exit-touchless', 2, 'ც'],
                    ['emergency-release', 2, 'ც'],
                    ['door-closer', 2, 'ც'],
                    ['door-contact', 2, 'ც'],
                    ['lock-psu', 2, 'ც'],
                    ['lock-battery', 2, 'ც'],
                    ['mifare-tags', 50, 'ც'],
                    ['cat6', 100, 'მ'],
                    ['lock-cable', 60, 'მ'],
                    ['endpoint-installation', 4, 'ც'],
                    ['door-installation', 2, 'ც'],
                    ['commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => true, 'tax' => false],
                'sort' => 330,
            ],

            // =================================================================
            // 4. შლაგბაუმების მონტაჟი (barrier-gate-installation)
            // =================================================================
            [
                'service' => 'barrier-gate-installation',
                'slug' => 'barrier-gate-starter-package',
                'title' => [
                    'ka' => 'დამწყები — შლაგბაუმის საბაზისო კომპლექტი (პულტით)',
                    'en' => 'Starter — Basic barrier gate package (remote control)',
                    'ru' => 'Стартовый — Базовый комплект шлагбаума (с пультами)',
                ],
                'description' => [
                    'ka' => 'ავტომატური შლაგბაუმი ZKTeco BGM1000, IR უსაფრთხოების ფოტოცელი, 2 პულტი, ფუნდამენტი, კვების კაბელი, მონტაჟი და ჩაბარება.',
                    'en' => 'ZKTeco BGM1000 automatic barrier, IR safety photocell, 2 remotes, foundation, power cabling, installation and commissioning.',
                    'ru' => 'Автоматический шлагбаум ZKTeco BGM1000, ИК-фотоэлемент, 2 пульта, фундамент, кабель питания, монтаж и сдача.',
                ],
                'items' => [
                    ['zkteco-bg-m1000', 1, 'ც'],
                    ['safety-photocell', 1, 'ც'],
                    ['remote-control', 2, 'ც'],
                    ['barrier-foundation', 1, 'ც'],
                    ['barrier-power-cable', 25, 'მ'],
                    ['barrier-installation', 1, 'ც'],
                    ['barrier-commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 410,
            ],
            [
                'service' => 'barrier-gate-installation',
                'slug' => 'barrier-gate-standard-package',
                'title' => [
                    'ka' => 'საშუალო — შლაგბაუმის სტანდარტული კომპლექტი (GSM + პულტები)',
                    'en' => 'Standard — Barrier gate package with GSM & remotes',
                    'ru' => 'Стандартный — Комплект шлагбаума с GSM и пультами',
                ],
                'description' => [
                    'ka' => 'Hikvision 4მ შლაგბაუმი, უსაფრთხოების ფოტოცელი, ტელეფონით გახსნის GSM მოდული, 4 პულტი, ფუნდამენტი, მონტაჟი და ტესტირება.',
                    'en' => 'Hikvision 4m barrier gate, safety photocell, GSM phone-call module, 4 remotes, foundation, installation and safety test.',
                    'ru' => 'Шлагбаум Hikvision 4м, фотоэлемент безопасности, GSM-модуль открытия по звонку, 4 пульта, фундамент, монтаж и тестирование.',
                ],
                'items' => [
                    ['hikvision-tmg4b0-4m', 1, 'ც'],
                    ['safety-photocell', 1, 'ც'],
                    ['gsm-relay', 1, 'ც'],
                    ['remote-control', 4, 'ც'],
                    ['barrier-foundation', 1, 'ც'],
                    ['barrier-power-cable', 30, 'მ'],
                    ['barrier-installation', 1, 'ც'],
                    ['barrier-commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => false, 'tax' => false],
                'sort' => 420,
            ],
            [
                'service' => 'barrier-gate-installation',
                'slug' => 'barrier-gate-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — ავტომატური LPR შლაგბაუმი (ნომრების ამოცნობა + UPS)',
                    'en' => 'Premium — Automatic LPR barrier gate (plate recognition + UPS)',
                    'ru' => 'Премиум — Автоматический LPR-шлагбаум (распознавание номеров + ИБП)',
                ],
                'description' => [
                    'ka' => 'პროფესიული შლაგბაუმი Hikvision DS-TMG51X, LPR კამერა სანომრე ნიშნების ავტომატური ამოცნობით, ფოტოცელი, ინდუქციური მარყუჟი, UPS, ფუნდამენტი და სრული მონტაჟი.',
                    'en' => 'Professional Hikvision DS-TMG51X barrier, LPR license plate camera, safety photocell, inductive loop, UPS, foundation and turnkey installation.',
                    'ru' => 'Профессиональный шлагбаум Hikvision DS-TMG51X, LPR-камера распознавания номеров, фотоэлемент, петля, ИБП, фундамент и монтаж под ключ.',
                ],
                'items' => [
                    ['hikvision-tmg51x', 1, 'ც'],
                    ['hikvision-tcg406-e', 1, 'ც'],
                    ['safety-photocell', 1, 'ც'],
                    ['loop-detector', 1, 'ც'],
                    ['lpr-network', 1, 'ც'],
                    ['barrier-ups', 1, 'ც'],
                    ['barrier-foundation', 1, 'ც'],
                    ['barrier-power-cable', 40, 'მ'],
                    ['barrier-network-cable', 40, 'მ'],
                    ['barrier-conduit', 30, 'მ'],
                    ['barrier-installation', 1, 'ც'],
                    ['barrier-commissioning', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => true, 'transport' => true, 'tax' => false],
                'sort' => 430,
            ],

            // =================================================================
            // 5. ბიზნესის IT მხარდაჭერა (business-it-support)
            // =================================================================
            [
                'service' => 'business-it-support',
                'slug' => 'it-support-starter-package',
                'title' => [
                    'ka' => 'დამწყები — IT მხარდაჭერა მცირე ოფისისთვის (5 კომპიუტერამდე)',
                    'en' => 'Starter — Small office IT support (up to 5 workstations)',
                    'ru' => 'Стартовый — IT-поддержка для малого офиса (до 5 ПК)',
                ],
                'description' => [
                    'ka' => '5 სამუშაო სადგურის მოვლა, 4 საათი დისტანციური და 2 საათი ადგილზე ვიზიტის მხარდაჭერა, საბაზისო დიაგნოსტიკა და უსაფრთხოება.',
                    'en' => 'Care for up to 5 workstations, 4 remote hours and 2 on-site support hours, baseline diagnostics and security.',
                    'ru' => 'Обслуживание до 5 рабочих мест, 4 часа удалённой и 2 часа выездной поддержки, базовая диагностика и безопасность.',
                ],
                'items' => [
                    ['workstation-service', 5, 'ც'],
                    ['remote-support', 4, 'სთ'],
                    ['onsite-support', 2, 'სთ'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => false, 'tax' => false],
                'sort' => 510,
            ],
            [
                'service' => 'business-it-support',
                'slug' => 'it-support-standard-package',
                'title' => [
                    'ka' => 'საშუალო — ბიზნეს IT მხარდაჭერა (15 კომპიუტერამდე)',
                    'en' => 'Standard — Business IT support (up to 15 workstations)',
                    'ru' => 'Стандартный — IT-поддержка бизнеса (до 15 ПК)',
                ],
                'description' => [
                    'ka' => '15 სამუშაო სადგურის ადმინისტრირება, 12 საათი დისტანციური და 6 საათი ადგილზე მხარდაჭერა, ქსელისა და პრინტერების გამართვა და პრიორიტეტული რეაგირება.',
                    'en' => 'Management of up to 15 workstations, 12 remote hours and 6 on-site hours, network & printer support with priority response.',
                    'ru' => 'Администрирование до 15 рабочих мест, 12 часов удалённой и 6 часов выездной поддержки, сеть, принтеры и приоритетное реагирование.',
                ],
                'items' => [
                    ['workstation-service', 15, 'ც'],
                    ['remote-support', 12, 'სთ'],
                    ['onsite-support', 6, 'სთ'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => true, 'tax' => false],
                'sort' => 520,
            ],
            [
                'service' => 'business-it-support',
                'slug' => 'it-support-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — კორპორატიული IT აუთსორსინგი და SLA (30 კომპიუტერამდე)',
                    'en' => 'Premium — Enterprise IT outsourcing & SLA (up to 30 workstations)',
                    'ru' => 'Премиум — Корпоративный IT-аутсорсинг и SLA (до 30 ПК)',
                ],
                'description' => [
                    'ka' => '30 სამუშაო სადგურის სრული IT მართვა, 25 საათი დისტანციური და 12 საათი ადგილზე ვიზიტები, პროაქტიული მონიტორინგი, ბექაფების კონტროლი და SLA.',
                    'en' => 'Complete IT management for up to 30 workstations, 25 remote hours and 12 on-site hours, proactive monitoring, backup audits and SLA.',
                    'ru' => 'Полное IT-управление до 30 рабочих мест, 25 часов удалённой и 12 часов выездной поддержки, мониторинг, контроль бэкапов и SLA.',
                ],
                'items' => [
                    ['workstation-service', 30, 'ც'],
                    ['remote-support', 25, 'სთ'],
                    ['onsite-support', 12, 'სთ'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => true, 'tax' => false],
                'sort' => 530,
            ],

            // =================================================================
            // 6. ოპერაციული სისტემების ინსტალაცია (operating-system-installation)
            // =================================================================
            [
                'service' => 'operating-system-installation',
                'slug' => 'os-installation-starter-package',
                'title' => [
                    'ka' => 'დამწყები — 1 კომპიუტერის OS ინსტალაცია და დრაივერები',
                    'en' => 'Starter — Single PC OS installation & drivers',
                    'ru' => 'Стартовый — Установка ОС и драйверов на 1 ПК',
                ],
                'description' => [
                    'ka' => 'ოპერაციული სისტემის სუფთა ინსტალაცია, ოფიციალური დრაივერები, საბაზისო პროგრამები და სისტემის ოპტიმიზაცია 1 კომპიუტერზე.',
                    'en' => 'Clean operating system installation, official drivers, essential software and optimization for 1 PC.',
                    'ru' => 'Чистая установка операционной системы, официальные драйверы, базовые программы и оптимизация на 1 ПК.',
                ],
                'items' => [
                    ['os-installation-labor', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => false, 'tax' => false],
                'sort' => 610,
            ],
            [
                'service' => 'operating-system-installation',
                'slug' => 'os-installation-standard-package',
                'title' => [
                    'ka' => 'საშუალო — OS ინსტალაცია, ლიცენზია და მონაცემების შენახვა',
                    'en' => 'Standard — OS installation, license & data migration',
                    'ru' => 'Стандартный — Установка ОС, лицензия и перенос данных',
                ],
                'description' => [
                    'ka' => 'ლიცენზირებული ოპერაციული სისტემა, სრული ინსტალაცია, დრაივერები, ფაილების უსაფრთხო შენახვა და გადატანა 1 სამუშაო სადგურზე.',
                    'en' => 'Licensed OS, full installation, drivers, safe data backup and migration for 1 workstation.',
                    'ru' => 'Лицензионная ОС, полная установка, драйверы, безопасное резервное копирование и перенос данных для 1 ПК.',
                ],
                'items' => [
                    ['os-license', 1, 'ც'],
                    ['os-installation-labor', 1, 'ც'],
                    ['data-migration', 1, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => false, 'tax' => false],
                'sort' => 620,
            ],
            [
                'service' => 'operating-system-installation',
                'slug' => 'os-installation-premium-package',
                'title' => [
                    'ka' => 'უმაღლესი — ოფისის 5 სამუშაო სადგურის სრული გამართვა და მიგრაცია',
                    'en' => 'Premium — Full setup & migration for 5 office workstations',
                    'ru' => 'Премиум — Полная настройка и миграция 5 офисных ПК',
                ],
                'description' => [
                    'ka' => '5 კომპიუტერის ლიცენზირებული OS ინსტალაცია, მონაცემების სრული მიგრაცია, ოფისის ქსელთან/პრინტერებთან ინტეგრაცია და უსაფრთხოების პოლიტიკები.',
                    'en' => 'Licensed OS setup for 5 PCs, full data migration, office network/printer integration and security hardening.',
                    'ru' => 'Лицензионная установка ОС на 5 ПК, полный перенос данных, подключение к офисной сети/принтерам и настройка безопасности.',
                ],
                'items' => [
                    ['os-license', 5, 'ც'],
                    ['os-installation-labor', 5, 'ც'],
                    ['data-migration', 5, 'ც'],
                ],
                'inclusions' => ['installation' => true, 'cabling' => false, 'transport' => true, 'tax' => false],
                'sort' => 630,
            ],
        ];
    }
}
