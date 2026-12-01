<?php

namespace Tests\Feature;

use App\Jobs\RevalidateFrontend;
use App\Support\FrontendRevalidator;
use Illuminate\Http\Client\Request as OutboundRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FrontendRevalidatorTest extends TestCase
{
    public function test_revalidation_is_queued_without_serializing_secret_into_job_payload(): void
    {
        Queue::fake();

        config()->set('app.frontend_url', 'https://safetech.example');
        config()->set('app.revalidate_secret', 'test-secret');

        FrontendRevalidator::revalidate('cms');

        Queue::assertPushed(
            RevalidateFrontend::class,
            fn (RevalidateFrontend $job): bool => $job->tag === 'cms'
                && $job->path === null
                && ! str_contains(serialize($job), 'test-secret'),
        );
    }

    public function test_revalidation_job_reads_runtime_secret_from_config_when_handling(): void
    {
        Http::fake([
            'https://safetech.example/api/revalidate' => Http::response(['success' => true], 200),
        ]);

        config()->set('app.frontend_url', 'https://safetech.example');
        config()->set('app.revalidate_secret', 'runtime-secret');

        (new RevalidateFrontend(tag: 'cms'))->handle();

        Http::assertSent(fn (OutboundRequest $request): bool => $request->url() === 'https://safetech.example/api/revalidate'
            && $request->hasHeader('x-secret', 'runtime-secret')
            && $request['tag'] === 'cms');
    }

    public function test_revalidation_is_skipped_when_configuration_is_missing(): void
    {
        Queue::fake();

        config()->set('app.frontend_url', '');
        config()->set('app.revalidate_secret', '');

        FrontendRevalidator::revalidate('cms');

        Queue::assertNothingPushed();
    }
}
