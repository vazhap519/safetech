<?php

namespace App\Support\Packages;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SupplierCheck
{
    // The approved price list stays authoritative. A changed offer requires review.
    private const PATHS = [
        '19983' => 'cctv-ka/ka/nvr-ka/nvr-hikvision-ds-7616ni-q2-16p-e-2sata-16ch-poe/',
        '19050' => 'ka-10/ka/hikvision-ups-ds-ups1000-eu-1000-va-600-w/',
        '11247' => 'ka-9/ka/ka/poe-ds-3e0109p-e-c-ka/',
        '11689' => 'ka-7/ka/utp-cat-5e-outdoor-ds-1ln5eo-uu-e-ka/',
        '13918' => 'ka-9/ka/ka/ds-3e0508-e-b-ka/',
        '14285' => 'ka-5/ka-4/ds-kis203t-ka/',
        '14298' => 'cctv-ka/ka/nvr-ka/nvr-ds-n204p-1sata-4ch-poe-ka/',
        '14378' => 'cctv-ka/category-33/ip-ka/hiwatch-ds-i200-l-c-2-8mm-ip-2mp-bullet-fix-ir30m-ka/',
        '14811' => 'cctv-ka/ka/nvr-ka/nvr-hiwatch-ds-n208p-1sata-8ch-poe/',
        '15048' => 'ka-9/ka/hikvision-ds-3e0108d-o/',
        '15380' => 'ka-5/ka-4/ds-kis605-p-c-ka/',
        '15756' => 'cctv-ka/ka/nvr-ka/nvr-hikvision-ds-7604ni-q1-4p-d-1sata-4ch-poe-ka/',
        '15758' => 'cctv-ka/ka/nvr-ka/nvr-hikvision-ds-7608ni-q1-8p-d-1sata-8ch-poe-ka/',
        '16121' => 'cctv-ka/category-33/ip-ka/ip-hikvision-ds-2cd1043g2-liu-2-8mm-4mp-bullet-ir-wl30m-hybrid-light-mic-ka/',
        '17193' => 'ka-5/ka-6/hikvision-ds-tmg4b0-la-6m-round/',
        '17842' => 'cctv-ka/category-33/ip-ka/ip-hikvision-ds-2cd1343g2-liu-2-8mm-4mp-turret-ir30m-ka/',
        '19313' => 'ka-5/ka-6/category-245/ds-tmg001-3d-3-6-6m-ds-tmg320-ll-lr/',
        '21513' => 'storage-devices-ka/ka/toshiba-hdd-6tb-hdwt860uzsva/',
        '05099' => 'ka-7/ka/utp-cat-5e-ds-1ln5e-e-e-ka/',
        '05651' => 'ka-7/ka/utp-cat-5e-ds-1ln5e-s-ka/',
    ];

    public static function latest(): array
    {
        $keys = array_map(fn ($code) => 'supplier:v1:'.$code, array_keys(self::PATHS));
        $values = Cache::many($keys);
        $result = [];
        foreach (self::PATHS as $code => $_) {
            $result[$code] = $values['supplier:v1:'.$code] ?? null;
        }
        // Also run on installations without a scheduler. Never wait for the supplier
        // while rendering, never probe more than one SKU per half hour on traffic.
        if (! app()->runningInConsole() && Cache::add('supplier:tick', 1, 1800)) {
            app()->terminating(fn () => self::refresh(1));
        }

        return $result;
    }

    public static function refresh(int $limit = 20): void
    {
        if ($limit <= 0 || Cache::has('supplier:pause')) {
            return;
        }
        foreach (self::PATHS as $code => $path) {
            if (! Cache::add('supplier:attempt:'.$code, 1, 86400)) {
                continue;
            }
            // An unsuccessful check cannot attest to an older price or stock.
            Cache::forever('supplier:v1:'.$code, ['available' => false, 'tetri' => null, 'date' => now('Asia/Tbilisi')->toDateString()]);
            try {
                $response = Http::timeout(7)->connectTimeout(3)->withoutRedirecting()
                    ->get('https://shop.neotech.ge/'.$path);
                $check = $response->ok() ? self::read($response->body(), (string) $code) : null;
                if ($check === null) {
                    Log::warning('Supplier check inconclusive', ['sku' => $code, 'status' => $response->status()]);
                } else {
                    Cache::forever('supplier:v1:'.$code, $check + ['date' => now('Asia/Tbilisi')->toDateString()]);
                }
                if (in_array($response->status(), [403, 429], true)) {
                    $retry = trim((string) $response->header('Retry-After'));
                    $delay = ctype_digit($retry) ? (int) $retry : (int) strtotime($retry) - time();
                    Cache::put('supplier:pause', true, max(86400, $delay));

                    return;
                }
            } catch (Throwable $error) {
                Log::warning('Supplier unreachable', ['sku' => $code, 'error' => get_class($error)]);
            }
            $limit -= 1;
            if ($limit <= 0) {
                return;
            }
            sleep(2);
        }
    }

    public static function read(string $html, string $code): ?array
    {
        // Only trust the main product block, never a recommended item or an old price.
        $plain = preg_replace('~<(script|style)\b[^>]*>.*?</\1>~is', '', $html);
        $plain = html_entity_decode(strip_tags(str_replace('<', ' <', $plain)), ENT_QUOTES | ENT_HTML5);
        $plain = preg_replace('/[\s\p{Z}]+/u', ' ', $plain);
        if (! $plain || ! preg_match('/კოდი\s*:\s*([0-9]+)\s+(.{1,160})/u', $plain, $match) || $match[1] !== $code) {
            return null;
        }
        if (preg_match('/^(?:[\d,. ]+₾\s*)?(შესაკვეთად დაგვიკავშირდით|არ არის მარაგში|არ არის გაყიდვაში)/u', $match[2])) {
            return ['available' => false, 'tetri' => null];
        }
        if (! preg_match('/^(\d{1,3}(?:,\d{3})+|\d+)\s*[. ]\s*(\d{2})\s*₾\s*გაყიდვაშია/u', $match[2], $price)) {
            return null;
        }

        $tetri = (int) str_replace(',', '', $price[1]) * 100 + (int) $price[2];

        return $tetri > 0 ? ['available' => true, 'tetri' => $tetri] : null;
    }
}
