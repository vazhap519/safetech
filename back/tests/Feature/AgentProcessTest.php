<?php

namespace Tests\Feature;

use Symfony\Component\Process\Process;
use Tests\TestCase;

class AgentProcessTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'agent-ci-');
    }

    protected function tearDown(): void
    {
        foreach (['', '-wal', '-shm', '-journal', '.resume'] as $suffix) {
            if (is_file($this->database.$suffix)) {
                unlink($this->database.$suffix);
            }
        }

        parent::tearDown();
    }

    private function worker(string $mode): Process
    {
        $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'app.env' => 'testing',
    'database.default' => 'sqlite',
    'database.connections.sqlite.database' => $argv[1],
    'database.connections.sqlite.busy_timeout' => 10000,
    'cache.default' => 'array',
    'cache.stores.database.connection' => 'sqlite',
    'cache.stores.database.lock_connection' => 'sqlite',
    'services.openai.api_key' => 'test-only',
    'services.openai.desk_daily_requests' => 1,
]);
\Illuminate\Support\Facades\DB::purge('sqlite');
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake(['api.openai.com/*' => function () {
    echo "MOCK_SENT\n";
    return \Illuminate\Support\Facades\Http::response([
        'status' => 'completed',
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Draft']]]],
    ]);
}]);
$db = \Illuminate\Support\Facades\DB::connection();
if ($argv[2] === 'setup') {
    if (\Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) {
        exit(2);
    }
    \App\Models\User::factory()->create(['is_admin' => true]);
} elseif ($argv[2] === 'hold') {
    if (!\Illuminate\Support\Facades\Cache::store('database')->lock('desk:briefing:daily', 90)->get()) {
        exit(2);
    }
    echo "READY\n";
    sleep(120);
} elseif ($argv[2] === 'slow-brief') {
    $paused = false;
    $db->listen(function ($query) use (&$paused) {
        if (!$paused && str_contains(strtolower($query->sql), 'agent_runs') && str_contains(strtolower($query->sql), 'exists') && str_contains(strtolower($query->sql), 'briefing_key')) {
            $paused = true;
            echo "READY\n";
            $deadline = microtime(true) + 125;
            while (!is_file($GLOBALS['argv'][1].'.resume')) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Resume barrier timed out');
                }
                usleep(100000);
            }
        }
    });
    exit(\Illuminate\Support\Facades\Artisan::call('agents:briefing'));
} elseif ($argv[2] === 'brief') {
    exit(\Illuminate\Support\Facades\Artisan::call('agents:briefing'));
} elseif ($argv[2] === 'budget') {
    $user = \App\Models\User::firstOrFail();
    config(['cms.admin.email' => $user->email]);
    auth()->setUser($user);
    app(\App\Application\Ai\AgentDesk::class)->run('sales', 1, 7, true);
} elseif ($argv[2] === 'inspect') {
    echo json_encode([
        'briefings' => $db->table('agent_runs')->where('status', 'daily')->count(),
        'reserved' => $db->table('agent_runs')->whereNotNull('model')->count(),
        'pending' => $db->table('agent_runs')->where('status', 'pending')->count(),
    ], JSON_THROW_ON_ERROR);
}
PHP;

        return new Process([PHP_BINARY, '-r', $script, $this->database, $mode], base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->database,
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
        ], null, 150);
    }

    public function test_independent_processes_share_briefing_and_model_limits(): void
    {
        $this->worker('setup')->mustRun();
        $workers = [];

        try {
            foreach (['brief', 'brief', 'budget', 'budget', 'budget', 'budget'] as $mode) {
                $process = $this->worker($mode);
                $workers[] = [$mode, $process];
                $process->start();
            }
            $sent = 0;
            foreach ($workers as [$mode, $process]) {
                $exit = $process->wait();
                $this->assertContains($exit, $mode === 'brief' ? [0, 1] : [0], $process->getErrorOutput());
                $sent += substr_count($process->getOutput(), 'MOCK_SENT');
            }
            $this->assertSame(1, $sent);
            $this->worker('brief')->mustRun();
            $state = json_decode($this->worker('inspect')->mustRun()->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(['briefings' => 1, 'reserved' => 1, 'pending' => 1], $state);
        } finally {
            foreach ($workers as [, $process]) {
                $process->stop(0);
            }
        }
    }

    public function test_killed_process_lock_recovers_after_real_lease_expiry(): void
    {
        $this->worker('setup')->mustRun();
        $holder = $this->worker('hold');
        $holder->start();

        try {
            $this->assertTrue($holder->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            $holder->stop(0, 9);
            $this->assertFalse($holder->isRunning());
            $this->assertSame(1, $this->worker('brief')->run());
            sleep(91);
            $this->worker('brief')->mustRun();
            $this->worker('brief')->mustRun();
            $state = json_decode($this->worker('inspect')->mustRun()->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(1, $state['briefings']);
        } finally {
            $holder->stop(0);
        }
    }

    public function test_live_expired_owner_and_successor_cannot_duplicate_briefing(): void
    {
        $this->worker('setup')->mustRun();
        $first = $this->worker('slow-brief');
        $first->start();

        try {
            $this->assertTrue($first->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
            sleep(91);
            $this->assertTrue($first->isRunning());
            $this->worker('brief')->mustRun();
            $this->assertTrue($first->isRunning());
            touch($this->database.'.resume');
            $this->assertSame(0, $first->wait(), $first->getErrorOutput());
            $state = json_decode($this->worker('inspect')->mustRun()->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(1, $state['briefings']);
        } finally {
            $first->stop(0);
        }
    }
}
