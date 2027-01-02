<?php

use App\Models\Estimate;
use App\Models\Service;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || ! in_array($argv[1] ?? '', ['prepare', 'verify'], true) || ! getenv('DRILL_DIRECTORY')) {
    exit(90);
}

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
Http::preventStrayRequests();

final class RestoreMarker implements ShouldQueue
{
    public function handle(): void
    {
        DB::table('restore_markers')->insert(['value' => 'processed']);
    }
}

$expected = ($argv[1] ?? '') === 'prepare' ? 'source.sqlite' : 'restored.sqlite';
throw_unless(app()->environment('testing') && DB::getDriverName() === 'sqlite'
    && DB::getDatabaseName() === getenv('DRILL_DIRECTORY').'/'.$expected && config('queue.default') === 'database');

$root = getenv('DRILL_DIRECTORY').'/'.pathinfo($expected, PATHINFO_FILENAME).'-media';
config(['filesystems.disks.public.root' => $root, 'media-library.image_driver' => 'gd',
    'media-library.temporary_directory_path' => getenv('DRILL_DIRECTORY').'/temp']);
app('filesystem')->forgetDisk('public');

function verifyDrillMedia(string $root): void
{
    $service = Service::where('slug', 'restore-media-fixture')->sole();
    $media = $service->getFirstMedia('services');
    throw_unless($media && $media->disk === 'public');
    foreach (['' => [64, 48], 'webp' => [1400, 900], 'social' => [1200, 630], 'thumb' => [720, 480]] as $conversion => $size) {
        $path = $media->getPath($conversion);
        throw_unless(str_starts_with($path, $root.'/') && is_file($path));
        $info = getimagesize($path);
        throw_unless($info && [$info[0], $info[1]] === $size
            && $info['mime'] === ($conversion === '' ? 'image/png' : 'image/webp'));
    }
}

if ($expected === 'source.sqlite') {
    $service = Service::create(['slug' => 'restore-media-fixture', 'name' => 'Restore fixture',
        'title' => 'Restore fixture', 'description' => 'Synthetic image']);
    $fixture = getenv('DRILL_DIRECTORY').'/fixture.png';
    imagepng(imagecreatetruecolor(64, 48), $fixture);
    $service->addMedia($fixture)->toMediaCollection('services');
    verifyDrillMedia($root);
    DB::statement('CREATE TABLE restore_markers (value TEXT UNIQUE)');
    $invoice = Estimate::create(['project_type' => 'service', 'final_total' => 120]);
    $invoice->payments()->create(['amount' => 40, 'method' => 'cash', 'paid_at' => now()]);
    $invoice->creditNotes()->create(['amount' => 20, 'reason' => 'Fixture', 'issued_at' => now()]);
    Queue::push(new RestoreMarker);
    exit(0);
}

verifyDrillMedia($root);
$invoice = Estimate::sole();
throw_unless($invoice->balanceDue() === 60.0 && $invoice->paidAmount() === 40.0 && $invoice->creditedAmount() === 20.0);
throw_unless(DB::table('jobs')->count() === 1);
throw_unless(Artisan::call('queue:work', ['--once' => true, '--tries' => 1]) === 0);
throw_unless(DB::table('jobs')->count() === 0 && DB::table('failed_jobs')->count() === 0);
throw_unless(DB::table('restore_markers')->where('value', 'processed')->count() === 1);
throw_unless(Artisan::call('schedule:list') === 0 && str_contains(Artisan::output(), 'agents:briefing'));
foreach (['daily' => false, 'weekly' => true] as $status => $weekly) {
    for ($attempt = 0; $attempt < 2; $attempt++) {
        throw_unless(Artisan::call('agents:briefing', ['--weekly' => $weekly]) === 0);
    }
    throw_unless(DB::table('agent_runs')->where('agent', 'management')->where('status', $status)->count() === 1);
}
echo "CMS original, three WebP conversions, invoice, payment, credit, worker and schedule verified.\n";
