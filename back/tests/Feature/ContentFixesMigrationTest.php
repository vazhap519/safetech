<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentFixesMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_fixes_georgian_project_labels_orthography_and_business_it_overview(): void
    {
        $project = Project::query()->create([
            'slug' => 'ethernet-project',
            'name' => 'კომპიუტერის გაწმენდა მტვირსგან ხაშურში',
            'title' => 'კომპიუტერის გაწმენდა მტვირსგან ხაშურში',
            'description' => 'Сетевая технология: Ethernet ქსელის გამართვა',
            'technology' => 'Сетевая технология: Ethernet',
            'specs' => [
                [
                    'label' => 'Сетевая технология',
                    'value' => 'Ethernet',
                    'translations' => [
                        'ru' => ['label' => 'Сетевая технология', 'value' => 'Ethernet'],
                    ],
                ],
            ],
            'is_published' => true,
        ]);

        $service = Service::query()->create([
            'slug' => 'business-it-support',
            'name' => 'IT მხარდაჭერა',
            'title' => 'IT მხარდაჭერა და ტექნიკური მომსახურება ბიზნესისთვის',
            'description' => 'ბიზნეს IT მხარდაჭერა',
            'overview' => [
                'title' => 'IT მხარდაჭერა და ტექნიკური მომსახურება ბიზნესისთვის',
                'paragraphs' => ['ბიზნეს IT მხარდაჭერა'],
                'stats' => [],
            ],
            'is_published' => true,
        ]);

        $migration = require database_path('migrations/2026_12_01_120000_fix_project_and_service_content_issues.php');
        $migration->up();

        $project->refresh();
        $service->refresh();

        $this->assertSame('კომპიუტერის გაწმენდა მტვრისგან ხაშურში', $project->title);
        $this->assertSame('კომპიუტერის გაწმენდა მტვრისგან ხაშურში', $project->name);
        $this->assertSame('ქსელური ტექნოლოგია: Ethernet', $project->technology);
        $this->assertSame('ქსელური ტექნოლოგია: Ethernet ქსელის გამართვა', $project->description);
        $this->assertSame('ქსელური ტექნოლოგია', $project->specs[0]['label']);
        $this->assertSame('Сетевая технология', $project->specs[0]['translations']['ru']['label']);

        $this->assertSame('რა შედის ბიზნეს IT მომსახურებაში', $service->overview['title']);
        $this->assertCount(6, $service->overview['paragraphs']);
    }
}
