<?php

namespace App\Jobs;

use App\Support\Seo\IndexNow;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SubmitIndexNowUrls implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 15;

    /** @var array<int, int> */
    public array $backoff = [30, 120];

    /** @param array<int, string> $urls */
    public function __construct(
        public array $urls,
    ) {}

    public function handle(): void
    {
        IndexNow::sendNow($this->urls);
    }
}
