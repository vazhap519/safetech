<?php

namespace App\Support\Catalog;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

final class IntellcomCatalog
{
    private const BASE = 'https://intellcom.net/api/v2/';

    private const PAUSE = 'intellcom:paused-until';

    private const RETRY = 'intellcom:rollover-retry';

    public function retryDue(): bool
    {
        return Cache::has(self::RETRY) && Cache::get(self::PAUSE, 0) <= time();
    }

    public function configured(): bool
    {
        return config('intellcom.enabled') === true && filled(config('intellcom.key'));
    }

    private function path(): string
    {
        $account = hash('sha256', config('intellcom.key').'|'.config('intellcom.contragent'));

        return storage_path('app/intellcom/'.$account.'.enc');
    }

    public function snapshot(): ?array
    {
        if (! $this->configured() || ! is_file($this->path())) {
            return null;
        }

        try {
            $raw = Crypt::decryptString(File::get($this->path()));
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

            return is_array($data) && isset($data['generated_at'], $data['products']) ? $data : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function refresh(bool $retry = false): int
    {
        if (! $this->configured()) {
            throw new RuntimeException('Intellcom არ არის ჩართული ან გასაღები აკლია.');
        }

        $lock = Cache::lock('intellcom:refresh', 900);
        if (! $lock->get()) {
            throw new RuntimeException('სინქრონიზაცია უკვე მიმდინარეობს.');
        }

        try {
            if (Cache::get(self::PAUSE, 0) > time()) {
                throw new RuntimeException('დაელოდეთ სინქრონიზაციის შემდეგ ინტერვალს.');
            }

            if ($retry && ! Cache::has(self::RETRY)) {
                throw new RuntimeException('განმეორებითი სინქრონიზაცია არ არის საჭირო.');
            }
            Cache::forget(self::RETRY);
            Cache::put(self::PAUSE, time() + 300, 300);
            $partner = trim((string) config('intellcom.contragent'));
            $query = $partner === '' ? [] : ['contragent' => $partner];
            $warehouses = $this->get('warehouses', $query);
            $categories = $this->get('categories', []);
            $locations = [];
            foreach ($warehouses['data'] as $location) {
                $code = $this->warehouseCode($location, $locations);
                $locations[$code] = $location['name']['ka'] ?? $code;
            }

            $groups = [];
            $this->flatten($categories['data'], $groups);
            $products = [];
            $page = 1;
            $total = null;
            $generated = null;
            $deadline = time() + 600;
            do {
                if (time() > $deadline) {
                    throw new RuntimeException('სინქრონიზაციის დრო ამოიწურა.');
                }

                $response = $this->get('products', $query + ['page' => $page, 'limit' => 100]);
                $meta = $response['meta'] ?? [];
                $total ??= $meta['total'] ?? null;
                $generated ??= $meta['generated_at'] ?? null;
                if ($page > 1 && is_string($meta['generated_at'] ?? null)
                    && $meta['generated_at'] !== $generated) {
                    // Discard the whole run. Only a scheduled retry may consume this marker.
                    if (! $retry) {
                        Cache::put(self::RETRY, true, 1200);
                    }

                    throw new RuntimeException('ჩამოტვირთვისას კატალოგის ვერსია შეიცვალა. ძველი ასლი შენარჩუნდა.', 40901);
                }
                if (! is_int($total) || $total < 1 || ($meta['total'] ?? null) !== $total
                    || ($meta['page'] ?? null) !== $page || ! is_bool($meta['has_next'] ?? null)
                    || ! is_string($generated) || ($meta['generated_at'] ?? null) !== $generated
                    || ! $response['data'] || count($response['data']) > 100) {
                    throw new RuntimeException('არასრული ან შეცვლილი კატალოგი. ძველი ასლი შენარჩუნდა.');
                }

                foreach ($response['data'] as $row) {
                    $item = $this->product($row, $partner !== '');
                    if (isset($products[$item['code']])) {
                        throw new RuntimeException('დუბლირებული კოდი.');
                    }
                    $products[$item['code']] = $item;
                }
                $page++;
            } while ($meta['has_next'] && count($products) < $total);

            $stamp = strtotime($generated);
            if ($meta['has_next'] || count($products) !== $total || ! $stamp || $stamp < time() - 3600 || $stamp > time() + 300
                || ($this->snapshot()['generated_at'] ?? 0) > $stamp) {
                throw new RuntimeException('არასრული ან მოძველებული მონაცემები.');
            }

            $json = json_encode([
                'generated_at' => $stamp, 'products' => $products, 'locations' => $locations, 'groups' => $groups,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

            File::ensureDirectoryExists(dirname($this->path()), 0700);
            File::replace($this->path(), Crypt::encryptString($json), 0600);

            return $total;
        } finally {
            $lock->release();
        }
    }

    private function certificateOptions(): array
    {
        $issuer = storage_path('app/intellcom/sslcom-r1.der');
        if (! is_file($issuer)) {
            return [];
        }

        $der = File::get($issuer);
        if (hash('sha256', $der) !== 'bfbc39e9fa2b84c9a92337e2344ee2381d8d3d3ae8ea75ef4e48e5807ed80c69') {
            throw new RuntimeException('Intellcom: შუალედური სერტიფიკატი არ ემთხვევა.');
        }

        $roots = File::get('/etc/ssl/certs/ca-certificates.crt');
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END CERTIFICATE-----\n";

        return ['verify' => true, 'curl' => [CURLOPT_CAINFO_BLOB => $roots."\n".$pem]];
    }

    private function get(string $resource, array $query): array
    {
        if (! app()->runningUnitTests()) {
            usleep(1100000);
        }

        $response = Http::withOptions($this->certificateOptions())->acceptJson()->withToken(config('intellcom.key'))->withoutRedirecting()
            ->connectTimeout(8)->timeout(30)->get(self::BASE.$resource, $query);

        if (! $response->ok()) {
            $code = $response->status();
            $delay = match ($code) {
                401, 403 => 86400,
                429 => max(300, (int) $response->header('Retry-After')),
                default => 300,
            };
            Cache::put(self::PAUSE, time() + $delay, $delay);

            throw new RuntimeException("Intellcom HTTP {$code}. პაუზა {$delay} წამი.", $code);
        }

        $data = $response->json();
        if (! is_array($data['data'] ?? null) || ! array_is_list($data['data'])) {
            throw new RuntimeException('უცნობი პასუხის ფორმატი.');
        }

        return $data;
    }

    private function flatten(array $rows, array &$groups): void
    {
        foreach ($rows as $row) {
            $groups[$row['id']] = $row['name']['ka'] ?? $row['name']['en'] ?? '';
            $this->flatten($row['children'] ?? [], $groups);
        }
    }

    private function price(mixed $price): ?string
    {
        if ($price === null) {
            return null;
        }
        if (! is_string($price) || ! preg_match('/^\d+(?:\.\d+)?$/D', $price)) {
            throw new RuntimeException('ფასის ფორმატი არასწორია.');
        }

        return (float) $price > 0 ? $price : null;
    }

    private function warehouseCode(mixed $location, array $seen): string
    {
        $code = $location['code'] ?? null;
        if (! is_string($code) || trim($code) === '' || trim($code) !== $code || isset($seen[$code])) {
            throw new RuntimeException('საწყობის კოდი არასწორია ან მეორდება.');
        }

        return $code;
    }

    public static function hasFullPack(array $stock, int $pack): bool
    {
        return $pack > 0 && (float) rtrim($stock['qty'], '+') >= $pack;
    }

    // Even a partial sum is a lower bound. A shortfall only proves a
    // conflict when all advertised warehouses report exact quantities.
    public static function stockConflict(array $item, array $locations): bool
    {
        $stock = $item['stock'] ?? [];
        $minimum = 0;
        // Missing warehouses can explain a shortfall, but no extra warehouse
        // can reduce the minimum already reported for this product.
        $bounded = ! $locations || count($locations) !== count($stock) || array_diff_key($locations, $stock) !== [];
        foreach ($stock as $warehouse) {
            $qty = $warehouse['qty'];
            $bounded = $bounded || str_ends_with($qty, '+');
            $minimum += (float) rtrim($qty, '+');
        }

        $total = (float) rtrim($item['qty'], '+');
        $delta = round($minimum - $total, 6);

        return ($delta > 0 && ! str_ends_with($item['qty'], '+')) || ($delta < 0 && ! $bounded);
    }

    private function stock(array $row): array
    {
        if (! is_bool($row['in_stock'] ?? null) || ! is_string($row['qty'] ?? null)
            || ! preg_match('/^\d+(?:\.\d+)?[+]?$/D', $row['qty'])) {
            throw new RuntimeException('მარაგის ფორმატი არასწორია.');
        }

        return [
            'qty' => $row['qty'],
            'available' => $row['in_stock'] && (float) rtrim($row['qty'], '+') > 0,
        ];
    }

    private function localized(mixed $field): string
    {
        foreach (is_array($field) ? [$field['ka'] ?? '', $field['en'] ?? ''] : [$field] as $value) {
            if (is_scalar($value) && filled($value)) {
                return trim(html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '</p>'], "\n", (string) $value)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        return '';
    }

    private function media(array $row): array
    {
        $details = [];
        foreach ((array) ($row['features'] ?? []) as $feature) {
            $title = $this->localized($feature['title'] ?? null);
            $value = $this->localized($feature['value'] ?? null);
            if ($title !== '' && $value !== '') {
                $details[] = [$title, $value];
            }
        }
        $photo = null;
        foreach ((array) ($row['images'] ?? []) as $image) {
            $url = $image['url'] ?? '';
            if (is_string($url) && preg_match('~\\Ahttps://intellcom\\.net/api/v2/media/img_[a-zA-Z0-9_-]+\\?[^\\s#]+\\z~', $url)
                && is_string($image['hash'] ?? null) && filled($image['hash']) && ($image['bytes'] ?? 0) <= 2097152) {
                parse_str(parse_url($url, PHP_URL_QUERY), $params);
                if (is_string($params['exp'] ?? null) && ctype_digit($params['exp']) && (int) $params['exp'] > time()
                    && is_string($params['sig'] ?? null) && filled($params['sig'])) {
                    $photo = ['key' => hash('sha256', $image['hash']), 'url' => $url, 'expires' => (int) $params['exp']];
                    break;
                }
            }
        }

        return [
            'description' => $this->localized($row['description_text'] ?? null) ?: $this->localized($row['description'] ?? null),
            'features' => $details,
            'photo' => $photo,
        ];
    }

    private function photoPath(string $key): string
    {
        return dirname($this->path()).'/photos/'.$key.'.jpg';
    }

    public function thumbnail(array $item): ?string
    {
        $key = $item['photo']['key'] ?? null;
        if (! $key || ! is_file($this->photoPath($key))) {
            return null;
        }

        return 'data:image/jpeg;base64,'.base64_encode(File::get($this->photoPath($key)));
    }

    public function cachePhotos(): int
    {
        if (! function_exists('imagejpeg') || Cache::has('intellcom:media-pause')) {
            return 0;
        }

        $count = 0;
        $deadline = time() + 50;
        $attempts = 0;
        foreach ($this->snapshot()['products'] ?? [] as $item) {
            $photo = $item['photo'] ?? null;
            if (! $photo || $photo['expires'] <= time() || is_file($this->photoPath($photo['key']))) {
                continue;
            }
            if ($attempts >= 120 || time() >= $deadline) {
                break;
            }
            if (! Cache::add('intellcom:photo:'.hash('sha256', $photo['url']), true, 900)) {
                continue;
            }
            $attempts++;
            try {
                $response = Http::timeout(5)->withoutRedirecting()->withOptions($this->certificateOptions() + [
                    'progress' => static function ($total, $received): void {
                        if (max($total, $received) > 2097152) {
                            throw new RuntimeException('Image too large');
                        }
                    },
                ])->get($photo['url']);
                if (in_array($response->status(), [401, 403, 429], true) || $response->serverError()) {
                    Cache::put('intellcom:media-pause', true, max(300, (int) $response->header('Retry-After')));
                    break;
                }
                if (! $response->ok() || strlen($response->body()) > 2097152) {
                    continue;
                }
                $size = @getimagesizefromstring($response->body());
                if (! $size || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                    || $size[0] * $size[1] > 8000000 || max($size[0], $size[1]) > 6000) {
                    continue;
                }
                $source = @imagecreatefromstring($response->body());
                if (! $source) {
                    continue;
                }
                $factor = min(1, 360 / max($size[0], $size[1]));
                $width = max(1, (int) ($size[0] * $factor));
                $height = max(1, (int) ($size[1] * $factor));
                $thumb = imagecreatetruecolor($width, $height);
                imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
                imagecopyresampled($thumb, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);
                unset($source);
                ob_start();
                try {
                    imagejpeg($thumb, null, 85);
                    $bytes = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                if ($bytes) {
                    $path = $this->photoPath($photo['key']);
                    File::ensureDirectoryExists(dirname($path), 0700);
                    File::replace($path, $bytes, 0600);
                    $count++;
                }
            } catch (Throwable) {
                // Do not log temporary signed URLs or interrupt product sync.
                continue;
            }
        }

        return $count;
    }

    private function product(array $row, bool $partner): array
    {
        if (! is_string($row['code_id'] ?? null) || ! preg_match('/^[0-9]{5}$/D', $row['code_id'])
            || ! is_bool($row['by_order'] ?? null) || ! is_array($row['warehouses'] ?? null)
            || ! array_key_exists('price', $row)
            || (isset($row['pack_qty']) && (! is_int($row['pack_qty']) || $row['pack_qty'] < 1))) {
            throw new RuntimeException('პროდუქტის მონაცემები არასრულია.');
        }

        $stock = [];
        foreach ($row['warehouses'] as $location) {
            $code = $this->warehouseCode($location, $stock);
            $stock[$code] = $this->stock($location);
        }

        return $this->stock($row) + $this->media($row) + [
            'code' => $row['code_id'],
            'model' => (string) $row['name'],
            'brand' => (string) $row['brand'],
            'name' => $this->localized($row['title'] ?? null) ?: (string) $row['name'],
            'categories' => $row['category_ids'] ?? [],
            'retail' => $this->price($row['price']),
            'cost' => $partner ? $this->price($row['price_partner'] ?? null) : null,
            'by_order' => $row['by_order'],
            'pack' => $row['pack_qty'] ?? 1,
            'warranty_days' => (int) ($row['warranty_days'] ?? 0),
            'stock' => $stock,
        ];
    }
}
