<?php

namespace App\Application\Ai;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class PublicAiBudget
{
    // Count attempts, including tool follow-ups and failed provider calls.
    public static function reserve(): void
    {
        $limit = (int) config('services.openai.public_daily_requests');
        if ($limit <= 0) {
            return;
        }

        $today = now();
        $key = 'ai:public:requests:'.$today->toDateString();
        $reserved = Cache::lock($key.':lock', 10)->get(function () use ($key, $limit, $today): bool {
            $used = (int) Cache::get($key, 0);

            return $used < $limit && Cache::put($key, $used + 1, $today->copy()->addDay());
        });

        if (! $reserved) {
            throw new RuntimeException('Public AI request budget unavailable.');
        }
    }
}
