<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class DatabaseQueueHealth
{
    /** @return array{pending: int, oldest: ?int, delayed: bool, threshold: int} */
    public static function snapshot(): array
    {
        $retry = (int) config('queue.connections.database.retry_after', 180);
        $threshold = max(1, (int) config('queue.health_stale_seconds', 300));
        // A reserved job becomes eligible again only when the worker lease expires.
        $row = DB::connection(config('queue.connections.database.connection'))
            ->table((string) config('queue.connections.database.table', 'jobs'))
            ->selectRaw('COUNT(*) AS total, MIN(CASE WHEN reserved_at IS NULL THEN available_at ELSE reserved_at + ? END) AS eligible_at', [$retry])
            ->first();
        $now = now()->timestamp;
        $age = $row->eligible_at === null || $row->eligible_at > $now
            ? null : $now - (int) $row->eligible_at;

        return ['pending' => (int) $row->total, 'oldest' => $age,
            'delayed' => $age !== null && $age > $threshold, 'threshold' => $threshold];
    }
}
