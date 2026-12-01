<?php

namespace Tests\Feature;

use App\Jobs\SubmitIndexNowUrls;
use App\Support\PublicContentCache;
use App\Support\Seo\IndexNow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IndexNowQueueTest extends TestCase
{
    public function test_indexnow_dispatches_queued_job_instead_of_blocking_http_in_production(): void
    {
        Queue::fake();
        Http::fake();

        $originalEnv = $this->app->environment();
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            Cache::put(PublicContentCache::key('indexnow-key'), str_repeat('a', 32), 600);
            config()->set('app.frontend_url', 'https://safetech.ge');

            IndexNow::submitPaths(['/services/security-camera-installation']);

            Http::assertNothingSent();
            Queue::assertPushed(
                SubmitIndexNowUrls::class,
                fn (SubmitIndexNowUrls $job): bool => $job->urls === ['https://safetech.ge/services/security-camera-installation'],
            );
        } finally {
            $this->app->detectEnvironment(fn (): string => $originalEnv);
        }
    }
}
