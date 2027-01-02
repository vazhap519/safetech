<?php

namespace Tests\Feature;

use App\Filament\Resources\FailedJobResource;
use App\Filament\Resources\FailedJobResource\Pages\ListFailedJobs;
use App\Filament\Widgets\QueueHealthOverview;
use App\Models\FailedJob;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class FailedJobResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_non_admin_cannot_access_failed_jobs_resource(): void
    {
        $url = FailedJobResource::getUrl();

        $this->get($url)
            ->assertRedirect('/admin/login');

        $nonAdmin = User::factory()->create([
            'email' => 'viewer@example.com',
            'is_admin' => false,
        ]);

        $this->actingAs($nonAdmin)
            ->get($url)
            ->assertForbidden();
    }

    public function test_dashboard_only_warns_after_scheduled_work_is_overdue(): void
    {
        $this->actingAs($this->administrator());
        $this->freezeTime();
        config(['queue.default' => 'database', 'queue.health_stale_seconds' => 60]);
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => now()->addMinute()->timestamp,
            'created_at' => now()->subHour()->timestamp,
        ]);

        Livewire::test(QueueHealthOverview::class)
            ->assertSee('გასაშვებად მზად მყოფი დავალება არ არის.')
            ->assertDontSee('Queue დაგვიანებულია');
        $this->travel(121)->seconds();
        Livewire::test(QueueHealthOverview::class)->assertSee('Queue დაგვიანებულია');
    }

    public function test_admin_sees_parsed_job_name_exception_headline_and_navigation_badge(): void
    {
        $admin = $this->administrator();

        $this->assertNull(FailedJobResource::getNavigationBadge());

        $failedJob = $this->insertFailedJob([
            'displayName' => 'App\\Jobs\\SubmitIndexNowUrls',
            'exception' => "RuntimeException: IndexNow endpoint returned HTTP 503\n#0 /var/www/safetech/back/app/Jobs/SubmitIndexNowUrls.php(42): handle()",
        ]);

        $this->assertSame('1', FailedJobResource::getNavigationBadge());

        $this->actingAs($admin)
            ->get(FailedJobResource::getUrl())
            ->assertOk()
            ->assertSee('SubmitIndexNowUrls')
            ->assertSee('RuntimeException: IndexNow endpoint returned HTTP 503');

        config()->set('queue.default', 'database');

        Livewire::test(QueueHealthOverview::class)
            ->assertSeeHtml(FailedJobResource::getUrl());

        $inspectComponent = Livewire::test(ListFailedJobs::class)
            ->mountTableAction('inspect', $failedJob);

        $mountedAction = $inspectComponent->instance()->getMountedAction();
        $this->assertNotNull($mountedAction);
        $this->assertSame('inspect', $mountedAction->getName());
        $this->assertSame($failedJob->getKey(), $mountedAction->getRecord()?->getKey());

        $modalHtml = $mountedAction->getModalContent()?->render() ?? '';
        $this->assertStringContainsString($failedJob->uuid, $modalHtml);
        $this->assertStringContainsString('IndexNow endpoint returned HTTP 503', $modalHtml);
    }

    public function test_retry_table_action_requeues_job_into_jobs_and_removes_failed_record(): void
    {
        config()->set('queue.default', 'database');

        $admin = $this->administrator();
        $failedJob = $this->insertFailedJob([
            'connection' => 'database',
            'queue' => 'default',
            'displayName' => 'App\\Jobs\\SubmitIndexNowUrls',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListFailedJobs::class)
            ->callTableAction('retry', $failedJob);

        $this->assertDatabaseMissing('failed_jobs', ['id' => $failedJob->id]);
        $this->assertSame(1, DB::table('jobs')->count());
    }

    public function test_retry_selected_bulk_and_retry_all_header_actions_requeue_jobs(): void
    {
        config()->set('queue.default', 'database');

        $admin = $this->administrator();
        $first = $this->insertFailedJob(['displayName' => 'App\\Jobs\\BulkOne']);
        $second = $this->insertFailedJob(['displayName' => 'App\\Jobs\\BulkTwo']);

        $this->actingAs($admin);

        Livewire::test(ListFailedJobs::class)
            ->callTableBulkAction('retrySelected', [$first])
            ->assertNotified();

        $this->assertDatabaseMissing('failed_jobs', ['id' => $first->id]);
        $this->assertDatabaseHas('failed_jobs', ['id' => $second->id]);
        $this->assertSame(1, DB::table('jobs')->count());

        Livewire::test(ListFailedJobs::class)
            ->callAction('retryAll')
            ->assertNotified();

        $this->assertSame(0, FailedJob::query()->count());
        $this->assertSame(2, DB::table('jobs')->count());
    }

    public function test_delete_table_action_removes_single_failed_job(): void
    {
        $admin = $this->administrator();
        $failedJob = $this->insertFailedJob([
            'displayName' => 'App\\Jobs\\FirstFailedJob',
        ]);
        $remainingJob = $this->insertFailedJob([
            'displayName' => 'App\\Jobs\\SecondFailedJob',
        ]);

        $this->actingAs($admin);

        Livewire::test(ListFailedJobs::class)
            ->callTableAction(DeleteAction::class, $failedJob);

        $this->assertDatabaseMissing('failed_jobs', ['id' => $failedJob->id]);
        $this->assertDatabaseHas('failed_jobs', ['id' => $remainingJob->id]);
    }

    public function test_flush_all_header_action_clears_all_failed_jobs(): void
    {
        $admin = $this->administrator();
        $this->insertFailedJob(['displayName' => 'App\\Jobs\\JobOne']);
        $this->insertFailedJob(['displayName' => 'App\\Jobs\\JobTwo']);

        $this->assertSame(2, FailedJob::query()->count());

        $this->actingAs($admin);

        Livewire::test(ListFailedJobs::class)
            ->callAction('flushAll');

        $this->assertSame(0, FailedJob::query()->count());
        $this->assertNull(FailedJobResource::getNavigationBadge());
    }

    public function test_exception_modal_view_escapes_html_and_script_tags(): void
    {
        $failedJob = $this->insertFailedJob([
            'displayName' => 'App\\Jobs\\MaliciousPayloadJob',
            'exception' => "<script>alert('xss')</script>\nStack line 2",
        ]);

        $html = view('filament.modals.failed-job-exception', ['record' => $failedJob])->render();

        $this->assertStringNotContainsString("<script>alert('xss')</script>", $html);
        $this->assertStringContainsString('&lt;script&gt;alert(&#039;xss&#039;)&lt;/script&gt;', $html);
        $this->assertStringContainsString('MaliciousPayloadJob', $html);
        $this->assertStringContainsString($failedJob->uuid, $html);
    }

    private function administrator(): User
    {
        config()->set('cms.admin.email', 'admin@example.com');

        return User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);
    }

    /**
     * @param  array{connection?: string, queue?: string, displayName?: string, exception?: string}  $overrides
     */
    private function insertFailedJob(array $overrides = []): FailedJob
    {
        $uuid = (string) Str::uuid();
        $displayName = $overrides['displayName'] ?? 'App\\Jobs\\ExampleJob';
        $payload = json_encode([
            'uuid' => $uuid,
            'displayName' => $displayName,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null,
            'maxExceptions' => null,
            'failOnTimeout' => false,
            'backoff' => null,
            'timeout' => null,
            'retryUntil' => null,
            'data' => [
                'commandName' => $displayName,
                'command' => 'O:8:"stdClass":0:{}',
            ],
        ], JSON_THROW_ON_ERROR);

        $id = DB::table('failed_jobs')->insertGetId([
            'uuid' => $uuid,
            'connection' => $overrides['connection'] ?? 'database',
            'queue' => $overrides['queue'] ?? 'default',
            'payload' => $payload,
            'exception' => $overrides['exception'] ?? "RuntimeException: Example queue failure\n#0 /app/Example.php(10): run()",
            'failed_at' => now(),
        ]);

        return FailedJob::query()->findOrFail($id);
    }
}
