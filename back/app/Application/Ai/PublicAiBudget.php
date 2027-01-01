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
        // Chat and vision workers may have different default caches.
        $shared = Cache::store('database');
        $reserved = $shared->lock($key.':lock', 10)->get(function () use ($shared, $key, $limit, $today): bool {
            $used = (int) $shared->get($key, 0);
            // Respect attempts counted by the previous version on this node.
            if (Cache::getDefaultDriver() !== 'database') {
                $used = max($used, (int) Cache::get($key, 0));
            }

            return $used < $limit && $shared->put($key, $used + 1, $today->copy()->addDay());
        });

        if (! $reserved) {
            throw new RuntimeException('Public AI request budget unavailable.');
        }
    }
}
