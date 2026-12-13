<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\ProjectCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProjectPublishDoesNotDispatchSocialWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishing_a_project_does_not_queue_or_send_social_webhook(): void
    {
        Queue::fake();
        Http::fake();

        $category = ProjectCategory::query()->create([
            'name' => 'CCTV',
            'slug' => 'cctv-social-check',
            'is_active' => true,
        ]);

        $project = Project::query()->create([
            'project_category_id' => $category->getKey(),
            'name' => 'Test Warehouse CCTV',
            'title' => 'Test Warehouse CCTV',
            'slug' => 'test-warehouse-cctv-no-social',
            'description' => 'Verified installation with zero outbound social automation calls.',
            'is_published' => true,
            'published_at' => now()->subMinute(),
        ]);

        $project->update([
            'published_at' => now(),
        ]);

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_cleanup_migration_prunes_only_deprecated_social_automation_jobs(): void
    {
        DB::table('failed_jobs')->insert([
            [
                'uuid' => '3aecc393-09e0-47f7-91a6-4d62e4ce3405',
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode(['displayName' => 'App\\Jobs\\PublishProjectToSocialAutomation']),
                'exception' => 'RuntimeException: Project publish webhook returned HTTP 404.',
                'failed_at' => now(),
            ],
            [
                'uuid' => '4becc393-09e0-47f7-91a6-4d62e4ce9999',
                'connection' => 'database',
                'queue' => 'default',
                'payload' => json_encode(['displayName' => 'App\\Jobs\\UnrelatedKeepJob']),
                'exception' => 'RuntimeException: Keep unrelated failure.',
                'failed_at' => now(),
            ],
        ]);

        $migration = require database_path('migrations/2026_12_13_000001_prune_project_social_automation_jobs.php');
        $migration->up();

        $this->assertDatabaseMissing('failed_jobs', [
            'uuid' => '3aecc393-09e0-47f7-91a6-4d62e4ce3405',
        ]);
        $this->assertDatabaseHas('failed_jobs', [
            'uuid' => '4becc393-09e0-47f7-91a6-4d62e4ce9999',
        ]);
    }
}
