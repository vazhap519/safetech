<?php

namespace Tests\Feature;

use App\Filament\Resources\ProjectResource\Pages\EditProject;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectTemporaryMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_temporary_gallery_upload_blocks_save_without_losing_existing_media(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $admin = User::factory()->create(['is_admin' => true]);
        config()->set('cms.admin.email', $admin->email);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $category = ProjectCategory::query()->create([
            'name' => 'Project category',
            'slug' => 'temporary-media-category',
        ]);

        $project = Project::query()->create([
            'category_id' => $category->id,
            'name' => 'Original project',
            'title' => 'Original project',
            'slug' => 'temporary-media-project',
            'description' => 'Original project description.',
            'seo_description' => 'Original project SEO description.',
            'image_alt' => 'Project image',
            'icon' => 'business',
            'accent' => 'primary',
            'is_published' => false,
        ]);

        $existing = $project
            ->addMedia(UploadedFile::fake()->image('existing.jpg', 40, 40))
            ->toMediaCollection('gallery', 'public');

        $page = Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['name' => 'Updated project'])
            ->set('data.media_gallery', [UploadedFile::fake()->image('new.jpg', 40, 40)]);

        $pending = collect($page->get('data.media_gallery'))
            ->first(fn (mixed $file): bool => $file instanceof TemporaryUploadedFile);

        $this->assertInstanceOf(TemporaryUploadedFile::class, $pending);
        $this->assertTrue($pending->exists());
        $pending->delete();

        $page->call('save')->assertHasFormErrors(['media_gallery']);

        $this->assertSame('Original project', $project->fresh()->name);
        $this->assertTrue($project->fresh()->getMedia('gallery')->contains('id', $existing->id));
        Storage::disk('public')->assertExists($existing->getPathRelativeToRoot());

        // A fresh upload should still pass every normal validation and save.
        $page->set('data.media_gallery', [UploadedFile::fake()->image('replacement.jpg', 40, 40)])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Updated project', $project->fresh()->name);
        $this->assertCount(1, $project->fresh()->getMedia('gallery'));
    }
}
