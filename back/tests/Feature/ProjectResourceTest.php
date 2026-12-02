<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_khashuri_project_copy_correction_is_scoped_and_idempotent(): void
    {
        $project = Project::query()->create([
            'slug' => 'kompiuteris-gatsmenda-mtvrisgan-khashurshi',
            'name' => 'კომპიუტერის განმენდა',
            'title' => 'კომპიუტერის განმენდა',
            'description' => 'ტექნიკოსმა განმინდა კომპიუტერი.',
            'seo_description' => 'კომპიუტერის განმენდა ხაშურში.',
            'translations' => ['ka' => ['title' => 'კომპიუტერის განმენდა']],
        ]);
        $other = $project->replicate();
        $other->slug = 'unrelated-project';
        $other->save();

        $migration = require database_path('migrations/2026_12_03_000001_correct_khashuri_project_copy.php');
        $migration->up();
        $migration->up();

        $project->refresh();
        $this->assertSame('კომპიუტერის გაწმენდა', $project->title);
        $this->assertSame('ტექნიკოსმა გაწმინდა კომპიუტერი.', $project->description);
        $this->assertSame('კომპიუტერის გაწმენდა', $project->translations['ka']['title']);
        $this->assertSame('კომპიუტერის განმენდა', $other->fresh()->title);
    }

    public function test_network_spec_correction_preserves_other_languages(): void
    {
        $project = Project::query()->create([
            'slug' => 'kerdzo-sakhlis-susti-denebis-infrastruqtura',
            'name' => 'Network project',
            'title' => 'Network project',
            'description' => 'Network project details.',
            'seo_description' => 'Network project details.',
            'specs' => [[
                'label' => 'Сетевая технология',
                'value' => 'Ethernet',
                'translations' => ['ru' => ['label' => 'Сетевая технология']],
            ]],
        ]);

        $migration = require database_path('migrations/2026_12_02_000001_correct_project_network_spec_label.php');
        $migration->up();
        $migration->up();

        $this->assertSame('ქსელის ტექნოლოგია', $project->fresh()->specs[0]['label']);
        $this->assertSame('Сетевая технология', $project->fresh()->specs[0]['translations']['ru']['label']);
    }

    public function test_detail_cards_with_missing_icons_return_safe_defaults(): void
    {
        Project::query()->create([
            'slug' => 'null-icon-project',
            'name' => 'Null icon project',
            'title' => 'Null icon project',
            'description' => 'A published project with incomplete CMS card data.',
            'challenges' => [
                ['icon' => null, 'title' => 'Challenge', 'description' => 'Details'],
            ],
            'solutions' => [
                ['icon' => null, 'title' => 'Solution', 'description' => 'Details'],
            ],
            'is_published' => true,
        ]);

        $this->getJson('/api/projects/null-icon-project')
            ->assertOk()
            ->assertJsonPath('data.challenges.0.icon', 'security')
            ->assertJsonPath('data.solutions.0.icon', 'settings');
    }

    public function test_project_summary_supports_bounded_pagination(): void
    {
        foreach (range(1, 12) as $index) {
            Project::query()->create([
                'slug' => "paginated-project-{$index}",
                'name' => "Paginated project {$index}",
                'title' => "Paginated project {$index}",
                'description' => 'Published project summary.',
                'is_published' => true,
            ]);
        }

        $this->getJson('/api/projects?view=summary&page=2&per_page=9')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.per_page', 9)
            ->assertJsonPath('meta.total', 12);
    }

    public function test_project_sitemap_view_returns_only_indexing_fields(): void
    {
        Project::query()->create([
            'slug' => 'sitemap-project',
            'name' => 'Sitemap project',
            'title' => 'Sitemap project title',
            'description' => 'Enough public content for an indexable project.',
            'scope' => [['label' => 'Large payload', 'value' => 'Must not leak into sitemap']],
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'seo' => ['noindex' => false, 'keywords' => ['private-payload']],
            'is_published' => true,
        ]);

        $this->getJson('/api/projects?view=sitemap&locale=ka')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'sitemap-project')
            ->assertJsonPath('data.0.indexable', true)
            ->assertJsonPath('data.0.seo.noindex', false)
            ->assertJsonMissingPath('data.0.scope')
            ->assertJsonMissingPath('data.0.seo.keywords')
            ->assertJsonMissingPath('data.0.gallery')
            ->assertJsonMissingPath('data.0.related');
    }
}
