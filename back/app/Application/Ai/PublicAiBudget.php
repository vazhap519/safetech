<?php

namespace App\Application\Ai;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

final class PublicAiBudget
{
    // Count attempts, including tool follow-ups and failed provider calls.
    public static function reserve(): void
    {
        $configured = config('services.openai.public_daily_requests');
        if ($configured === 0 || $configured === '0') {
            return;
        }

        $limit = filter_var($configured, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ((! is_int($configured) && ! is_string($configured)) || $limit === false) {
            throw new RuntimeException('Public AI request budget unavailable.');
        }

        $today = now();
        $key = 'ai:public:requests:'.$today->toDateString();
        // Chat and vision workers may have different default caches.
        $shared = Cache::store('database');
        $reserved = $shared->lock($key.':lock', 10)->get(function () use ($shared, $key, $limit, $today): bool {
            $recorded = (int) $shared->get($key, 0);
            $used = $recorded;
            // Respect attempts counted by the previous version on this node.
            if (Cache::getDefaultDriver() !== 'database') {
                $used = max($used, (int) Cache::get($key, 0));
            }

            $expires = $today->copy()->addDay();
            if ($used >= $limit) {
                // Publish an exhausted legacy counter even when no new call is allowed.
                if ($used > $recorded) {
                    $shared->put($key, $used, $expires);
                }

                return false;
            }

            return $shared->put($key, $used + 1, $expires);
        });

        if (! $reserved) {
            throw new RuntimeException('Public AI request budget unavailable.');
        }
    }
}
