<?php

namespace Tests\Feature;

use App\Filament\Support\CmsMediaUpload;
use App\Models\Page;
use App\Models\Partner;
use App\Models\Project;
use App\Models\SeoPage;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\TeamMember;
use App\Models\Testimonial;
use App\Support\CmsMedia;
use App\Support\DeploymentInfo;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CmsMediaUploadConfigurationTest extends TestCase
{
    public function test_livewire_temporary_uploads_accept_cms_images(): void
    {
        $this->assertSame('local', config('livewire.temporary_file_upload.disk'));
        $this->assertSame('livewire-tmp', config('livewire.temporary_file_upload.directory'));
        $this->assertSame(10, config('livewire.temporary_file_upload.max_upload_time'));

        $rules = config('livewire.temporary_file_upload.rules', []);

        $this->assertContains('max:'.CmsMedia::MAX_FILE_SIZE_KB, $rules);

        $mimeRule = collect($rules)->first(fn (mixed $rule): bool => is_string($rule) && str_starts_with($rule, 'mimetypes:'));
        $this->assertIsString($mimeRule);
        $allowedMimes = explode(',', substr($mimeRule, strlen('mimetypes:')));

        foreach (CmsMedia::IMAGE_MIME_TYPES as $mimeType) {
            $this->assertContains($mimeType, $allowedMimes);
        }

        $this->assertContains('text/csv', $allowedMimes);
        $this->assertContains('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $allowedMimes);
    }

    public function test_all_active_cms_media_collections_use_the_public_disk(): void
    {
        $models = [
            new Partner,
            new Page,
            new Project,
            new SeoPage,
            new Service,
            new SiteSetting,
            new TeamMember,
            new Testimonial,
        ];

        foreach ($models as $model) {
            foreach ($model->getRegisteredMediaCollections() as $collection) {
                $this->assertSame(
                    'public',
                    $collection->diskName,
                    sprintf('%s:%s must use the public disk.', $model::class, $collection->name),
                );
            }
        }
    }

    public function test_proxy_and_php_limits_are_larger_than_the_cms_limit(): void
    {
        $phpConfiguration = file_get_contents(public_path('.user.ini'));
        $nginxConfiguration = file_get_contents(CmsMediaUpload::nginxConfigSourcePath());

        $this->assertIsString($phpConfiguration);
        $this->assertStringContainsString('file_uploads = On', $phpConfiguration);
        $this->assertStringContainsString('upload_max_filesize = 20M', $phpConfiguration);
        $this->assertStringContainsString('post_max_size = 25M', $phpConfiguration);
        $this->assertStringContainsString('max_file_uploads = 50', $phpConfiguration);

        $this->assertIsString($nginxConfiguration);
        $this->assertStringContainsString('client_max_body_size 25m;', $nginxConfiguration);
        $this->assertStringContainsString('client_body_timeout 120s;', $nginxConfiguration);
    }

    public function test_upload_smoke_command_validates_a_two_megabyte_png_and_storage_round_trip(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->artisan('cms:upload-smoke')
            ->expectsOutput('CMS upload smoke test passed.')
            ->assertSuccessful();

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_health_endpoint_remains_stateless_and_never_returns_upload_credentials(): void
    {
        $nonce = Str::uuid()->toString();
        $signature = hash_hmac('sha256', $nonce, (string) config('app.key'));

        $this->withHeaders([
            'X-SafeTech-Upload-Probe-Nonce' => $nonce,
            'X-SafeTech-Upload-Probe-Signature' => $signature,
        ])->getJson('/api/health')
            ->assertOk()
            ->assertJsonMissingPath('request_root')
            ->assertJsonMissingPath('csrf_token')
            ->assertJsonMissingPath('livewire_upload_url');
    }

    public function test_web_upload_probe_requires_hmac_and_establishes_a_csrf_session(): void
    {
        $this->getJson('/_safetech/upload-probe')->assertNotFound();

        $nonce = Str::uuid()->toString();
        $signature = hash_hmac('sha256', $nonce, (string) config('app.key'));

        $response = $this->withHeaders([
            'X-SafeTech-Upload-Probe-Nonce' => $nonce,
            'X-SafeTech-Upload-Probe-Signature' => $signature,
        ])->getJson('/_safetech/upload-probe');

        $response
            ->assertOk()
            ->assertJsonPath('request_root', 'http://localhost:8000')
            ->assertJsonStructure(['csrf_token', 'livewire_upload_url'])
            ->assertCookie((string) config('session.cookie'));

        $this->assertNotEmpty($response->json('csrf_token'));
        $this->assertStringContainsString(
            '/livewire/upload-file',
            (string) $response->json('livewire_upload_url'),
        );
    }

    public function test_upload_smoke_command_checks_the_public_browser_session_csrf_and_livewire_endpoint(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $commit = str_repeat('a', 40);
        DeploymentInfo::writeCommit($commit);

        Http::fake(function (Request $request) use ($commit) {
            if (str_contains($request->url(), '/_safetech/upload-probe')) {
                return Http::response([
                    'status' => 'ok',
                    'commit' => $commit,
                    'request_root' => 'https://api.example.test',
                    'csrf_token' => 'csrf-token',
                    'livewire_upload_url' => 'https://api.example.test/livewire/upload-file?expires=1&signature=test',
                ]);
            }

            if (str_contains($request->url(), '/livewire/upload-file')) {
                return Http::response(['paths' => ['livewire-tmp/smoke.png']]);
            }

            return Http::response(status: 404);
        });

        $this->artisan('cms:upload-smoke', [
            '--http-base-url' => 'https://api.example.test',
        ])
            ->expectsOutput('CMS upload smoke test passed.')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(
            fn (Request $request): bool => str_contains($request->url(), '/_safetech/upload-probe')
                && filled($request->header('X-SafeTech-Upload-Probe-Nonce'))
                && filled($request->header('X-SafeTech-Upload-Probe-Signature')),
        );
        Http::assertSent(
            fn (Request $request): bool => str_contains($request->url(), '/livewire/upload-file')
                && $request->method() === 'POST'
                && in_array('csrf-token', $request->header('X-CSRF-TOKEN'), true),
        );
    }

    public function test_upload_smoke_command_rejects_a_livewire_url_with_the_wrong_origin(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $commit = str_repeat('a', 40);
        DeploymentInfo::writeCommit($commit);

        Http::fake([
            'https://api.example.test/_safetech/upload-probe*' => Http::response([
                'status' => 'ok',
                'commit' => $commit,
                'request_root' => 'https://api.example.test',
                'csrf_token' => 'csrf-token',
                'livewire_upload_url' => 'http://api.example.test/livewire/upload-file?signature=test',
            ]),
        ]);

        $this->artisan('cms:upload-smoke', [
            '--http-base-url' => 'https://api.example.test',
        ])
            ->expectsOutputToContain('Livewire generated the upload URL')
            ->assertFailed();
    }

    public function test_upload_smoke_command_rejects_a_stale_public_backend(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        DeploymentInfo::writeCommit(str_repeat('a', 40));

        Http::fake([
            'https://api.example.test/_safetech/upload-probe*' => Http::response([
                'status' => 'ok',
                'commit' => str_repeat('b', 40),
            ]),
        ]);

        $this->artisan('cms:upload-smoke', [
            '--http-base-url' => 'https://api.example.test',
        ])
            ->expectsOutputToContain('The public API is serving commit')
            ->assertFailed();
    }
}
