<?php

namespace App\Support\Packages;

use App\Models\SiteSetting;
use Barryvdh\DomPDF\Facade\Pdf;

final class EquipmentCatalog
{
    // Public prices in tetri, checked against the online filter on 2026-12-18.
    // No physical stock count or branch availability is implied.
    private const PARTS = [
        '19983' => ['security-camera-installation', 'Hikvision DS-7616NI-Q2/16P(E)', 107600, '16-არხიანი PoE ჩამწერი', '16-channel PoE NVR', 'PoE-регистратор на 16 каналов'],
        '19050' => ['security-camera-installation', 'Hikvision DS-UPS1000 EU', 24800, 'უწყვეტი კვების წყარო 1000 VA / 600 W', 'UPS 1000 VA / 600 W', 'ИБП 1000 ВА / 600 Вт'],
        '21513' => ['security-camera-installation', 'Toshiba HDWT860UZSVA', 94600, 'მყარი დისკი 6 TB', '6 TB hard drive', 'Жёсткий диск 6 ТБ'],
        '16121' => ['security-camera-installation', 'Hikvision DS-2CD1043G2-LIU 2.8 mm', 26100, '4 MP IP კამერა', '4 MP IP camera', 'IP-камера 4 Мп'],
        '17842' => ['security-camera-installation', 'Hikvision DS-2CD1343G2-LIU 2.8 mm', 25500, '4 MP IP კამერა', '4 MP IP camera', 'IP-камера 4 Мп'],
        '14378' => ['security-camera-installation', 'HiWatch DS-I200-L(C) 2.8 mm', 11800, '2 MP IP კამერა', '2 MP IP camera', 'IP-камера 2 Мп'],
        '14298' => ['security-camera-installation', 'DS-N204P(C)', 29100, '4-არხიანი PoE ჩამწერი', '4-channel PoE NVR', 'PoE-регистратор на 4 канала'],
        '14811' => ['security-camera-installation', 'HiWatch DS-N208P', 39500, '8-არხიანი PoE ჩამწერი', '8-channel PoE NVR', 'PoE-регистратор на 8 каналов'],
        '15756' => ['security-camera-installation', 'Hikvision DS-7604NI-Q1/4P(D)', 52600, '4-არხიანი PoE ჩამწერი', '4-channel PoE NVR', 'PoE-регистратор на 4 канала'],
        '15758' => ['security-camera-installation', 'Hikvision DS-7608NI-Q1/8P(D)', 69900, '8-არხიანი PoE ჩამწერი', '8-channel PoE NVR', 'PoE-регистратор на 8 каналов'],
        '11689' => ['low-voltage-cabling', 'CAT 5e UTP DS-1LN5EO-UU/E', 156, 'გარე ქსელის კაბელი', 'Outdoor network cable', 'Уличный сетевой кабель'],
        '05099' => ['low-voltage-cabling', 'CAT 5e UTP DS-1LN5E-E/E', 132, 'ქსელის კაბელი', 'Network cable', 'Сетевой кабель'],
        '05651' => ['low-voltage-cabling', 'CAT 5e UTP DS-1LN5E-S', 163, 'ქსელის კაბელი', 'Network cable', 'Сетевой кабель'],
        '15048' => ['network-installation-configuration', 'Hikvision DS-3E0108D-O', 3400, 'ქსელის კომუტატორი', 'Network switch', 'Коммутатор'],
        '13918' => ['network-installation-configuration', 'DS-3E0508-E(B)', 11300, 'ქსელის კომუტატორი', 'Network switch', 'Коммутатор'],
        '11247' => ['network-installation-configuration', 'DS-3E0109P-E (C)', 29600, 'PoE კომუტატორი', 'PoE switch', 'Коммутатор PoE'],
        '17193' => ['barrier-gate-installation', 'Hikvision DS-TMG4B0-LA (6 m)', 310100, 'შლაგბაუმი', 'Barrier gate', 'Шлагбаум'],
        '19313' => ['barrier-gate-installation', 'DS-TMG001-3D (3.6–6 m)', 28800, 'შლაგბაუმის ისარი', 'Barrier arm', 'Стрела шлагбаума'],
        '15380' => ['intercom-access-control-installation', 'DS-KIS605-P(C)', 60800, 'IP ვიდეოდომოფონი', 'IP video intercom', 'IP-видеодомофон'],
        '14285' => ['intercom-access-control-installation', 'DS-KIS203T', 39100, 'ვიდეოდომოფონი', 'Video intercom', 'Видеодомофон'],
    ];

    private const KITS = [
        'starter-2' => ['2 × 2 MP · HiWatch', ['14378' => 2, '14298' => 1]],
        'standard-4' => ['4 × 4 MP · Hikvision', ['16121' => 2, '17842' => 2, '15756' => 1]],
        'premium-8' => ['8 × 4 MP · Hikvision', ['16121' => 4, '17842' => 4, '15758' => 1]],
    ];

    public static function listings(string $locale): array
    {
        $lang = ['ka' => 0, 'en' => 1, 'ru' => 2][$locale] ?? 0;
        $offers = [];
        $entries = self::KITS;
        foreach (self::KITS as $key => [$label, $parts]) {
            $entries[$key.'-archive'] = [$label, $parts + ['21513' => 1, '05099' => 305]];
        }
        $entries['premium-16-archive'] = ['16 × 4 MP · Hikvision + UPS', [
            '16121' => 8, '17842' => 8, '19983' => 1, '21513' => 1, '05099' => 305, '19050' => 1,
        ]];
        $checks = SupplierCheck::latest();
        foreach (self::PARTS as $code => $part) {
            $entries[$code] = ['', [$code => $part[0] === 'low-voltage-cabling' ? 305 : 1]];
        }

        foreach ($entries as $key => [$label, $quantities]) {
            $first = self::PARTS[array_key_first($quantities)];
            $kit = count($quantities) > 1;
            $cable = $first[0] === 'low-voltage-cabling';
            $items = [];
            $total = 0;
            $archive = isset($quantities['21513']) && $kit;
            $checked = [];
            $current = true;
            foreach ($quantities as $code => $quantity) {
                $part = self::PARTS[$code];
                $check = $checks[$code] ?? null;
                $checked[] = $check['date'] ?? '2026-12-18';
                if ($check && (! $check['available'] || $check['tetri'] !== $part[2])) {
                    $current = false;
                }
                $line = $quantity * $part[2];
                $total += $line;
                $items[] = [
                    'key' => (string) $code,
                    'name' => $part[3 + $lang],
                    'model' => $part[1],
                    'category' => 'equipment',
                    'quantity' => $quantity,
                    'unit' => $part[0] === 'low-voltage-cabling' ? ['მ', 'm', 'м'][$lang] : ['ც', 'pc', 'шт.'][$lang],
                    'unitPrice' => $part[2] / 100,
                    'lineTotal' => $line / 100,
                ];
            }

            $title = $first[3 + $lang].' · '.$first[1];
            $description = ['პროდუქტის კოდი ', 'Product code ', 'Код товара '][$lang].$key;
            if ($kit) {
                $title = $label.' · '.['კამერები და PoE ჩამწერი', 'Cameras and PoE NVR', 'Камеры и PoE-регистратор'][$lang];
                if ($archive) {
                    $title .= [' + 6 TB დისკი და 305 მ CAT 5e', ' + 6 TB HDD and 305 m CAT 5e', ' + диск 6 ТБ и 305 м CAT 5e'][$lang];
                }
                $description = implode(' · ', array_map(fn ($item) => $item['quantity'].($item['quantity'] === 305 ? ' m · ' : ' × ').$item['model'], $items))
                    .($archive ? '.' : ['. მყარი დისკი და კაბელი არ შედის.', '. HDD and cable excluded.', '. Диск и кабель не включены.'][$lang]);
            } elseif ($cable) {
                $description = number_format($first[2] / 100, 2).[
                    ' ₾/მ · მინიმუმ 305 მ. მითითებულია სრული ხვეულის ფასი.',
                    ' ₾/m · Minimum 305 m. Price per reel.',
                    ' ₾/м · Минимум 305 м. Цена за бухту.',
                ][$lang];
            }

            $date = min($checked);
            $current = $current && $date >= now('Asia/Tbilisi')->subDays(7)->toDateString();
            if (! $current) {
                foreach ($items as &$item) {
                    $item['unitPrice'] = $item['lineTotal'] = null;
                }
                unset($item);
                if ($cable) {
                    $description = ['სრული ხვეული · 305 მ', 'Full reel · 305 m', 'Бухта · 305 м'][$lang];
                }
            }
            $offers[] = [
                'id' => -1 - count($offers),
                'slug' => 'equipment-'.$key,
                'title' => $title,
                'description' => $description,
                'service' => ['slug' => $first[0]],
                'items' => $items,
                'equipmentListing' => true,
                'bundle' => $kit,
                'availability' => $current
                    ? ['ფასის შემოწმების თარიღი · ', 'Price checked · ', 'Цена проверена · '][$lang].implode('.', array_reverse(explode('-', $date)))
                    : ['ფასი და მარაგი დასაზუსტებელია', 'Please confirm price and stock', 'Уточните цену и наличие'][$lang],
                'warranty' => '',
                'inclusions' => ['installation' => false, 'cabling' => $archive, 'transport' => false, 'tax' => null],
                'price' => ! $current ? ['status' => 'quote', 'amount' => null, 'currency' => 'GEL', 'complete' => false] : [
                    'status' => 'fixed', 'amount' => $total / 100, 'currency' => 'GEL',
                    'complete' => true, 'equipmentComplete' => true, 'equipmentAmount' => $total / 100, 'hasLaborItems' => false,
                ],
            ];
        }

        return $offers;
    }

    public static function render(array $offer, string $locale): string
    {
        $lang = ['ka' => 0, 'en' => 1, 'ru' => 2][$locale] ?? 0;
        abort_if($offer['price']['amount'] === null, 404);
        $notice = ['ინსტალაცია ამ ფასში არ შედის!', 'Installation is not included in this price!', 'Монтаж в эту цену не входит!'][$lang];
        $settings = SiteSetting::query()->public()->where('key', 'contact')->first()?->value ?? [];
        $phone = trim((string) ($settings['phone'] ?? ''));
        $digits = preg_replace('/\D/', '', $phone);
        if (preg_match('/^(5\d{8}|32\d{7})$/', $digits)) {
            $digits = '995'.$digits;
        }
        $contact = [
            'ფასისა და მარაგის გადასამოწმებლად მოგვწერეთ ან დაგვიკავშირდით ნომერზე',
            'Message us to check price and availability or call',
            'Для уточнения цены и наличия напишите нам или позвоните',
        ][$lang];
        $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans;color:#172b46;font-size:11pt}h1{font-size:16pt}h2{color:#006677}table{width:100%;border-collapse:collapse}td{padding:10px 5px;border-bottom:1px solid #bbd4df}p{line-height:1.6}a{color:#006677}</style></head><body>';
        $html .= '<h2>SafeTech Georgia</h2><h1>'.e($offer['title']).'</h1><p>'.e($offer['description']).'</p><table>';
        foreach ($offer['items'] as $item) {
            $html .= '<tr><td>'.e($item['model']).'</td><td>'.e($item['quantity'].' '.$item['unit']).' × '.number_format($item['unitPrice'], 2).'</td><td>'.number_format($item['lineTotal'], 2).' GEL</td></tr>';
        }
        $html .= '</table><h2>'.number_format($offer['price']['amount'], 2).' GEL</h2><p>'.e($offer['availability']).'</p>';
        $html .= '<p><strong>'.e($notice).'</strong></p>';
        if (preg_match('/^[1-9][0-9]{7,14}$/', $digits)) {
            $html .= '<p>'.e($contact).' <a href="tel:+'.$digits.'">'.e($phone).'</a></p>';
        }
        $path = ($settings['packages_enabled'] ?? true) ? 'packages' : 'contact';
        $html .= '<p><a href="https://safetech.ge/'.$path.'">safetech.ge</a></p></body></html>';

        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }
}
