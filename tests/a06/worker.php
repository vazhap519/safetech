<?php

if (getenv('APP_ENV') !== 'testing' || getenv('DB_HOST') !== 'db' || getenv('DB_DATABASE') !== 'a06_synthetic' || getenv('DB_CONNECTION') !== 'pgsql') {
    exit(90);
}
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config([
    'app.env' => 'testing',
    'database.default' => 'pgsql',
    'cache.default' => 'array',
    'cache.stores.database.connection' => 'pgsql',
    'cache.stores.database.lock_connection' => 'pgsql',
    'services.openai.api_key' => 'test-only',
    'services.openai.desk_daily_requests' => 1,
]);
\Illuminate\Support\Facades\DB::purge('pgsql');
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake(['api.openai.com/*' => function () {
    echo "MOCK_SENT\n";
    return \Illuminate\Support\Facades\Http::response([
        'status' => 'completed',
        'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'Draft']]]],
    ]);
}]);
$db = \Illuminate\Support\Facades\DB::connection();
if ($argv[1] === 'setup') {
    if (\Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) {
        exit(2);
    }
    $db->statement('CREATE TABLE a06_barrier (name varchar(40) PRIMARY KEY)');
    \App\Models\User::factory()->create(['is_admin' => true]);
} elseif ($argv[1] === 'ledger') {
    // Observe the actual lock between balance validation and INSERT using a second session.
    config(['database.connections.ledger_probe' => config('database.connections.pgsql')]);
    $probe = \Illuminate\Support\Facades\DB::connection('ledger_probe');
    $invoice = \App\Models\Estimate::create(['project_type' => 'service', 'final_total' => 100]);
    $locked = 0;
    $check = function () use ($probe, $invoice, &$locked) {
        try {
            $probe->table('estimates')->where('id', $invoice->id)->lock('for update nowait')->first();
            throw new RuntimeException('Invoice was not locked during ledger write');
        } catch (\Illuminate\Database\QueryException $exception) {
            if ($exception->getCode() !== '55P03') {
                throw $exception;
            }
            $locked++;
        }
    };
    \App\Models\EstimatePayment::creating($check);
    \App\Models\EstimateCreditNote::creating($check);
    $invoice->payments()->create(['amount' => 40, 'paid_at' => now(), 'method' => 'cash']);
    $invoice->creditNotes()->create(['amount' => 60, 'reason' => 'Synthetic', 'issued_at' => now()]);
    $row = $probe->table('estimates')->where('id', $invoice->id)->lock('for update nowait')->first();
    if ($locked !== 2 || $row->payment_status !== 'paid' || $invoice->fresh()->balanceDue() !== 0.0) {
        throw new RuntimeException('Incorrect committed ledger state');
    }
    echo "LEDGER_OK\n";
} elseif ($argv[1] === 'hold') {
    if (!\Illuminate\Support\Facades\Cache::store('database')->lock('desk:briefing:daily', 90)->get()) {
        exit(2);
    }
    $db->table('a06_barrier')->insert(['name' => 'ready']);
    echo "READY\n";
    sleep(120);
} elseif ($argv[1] === 'slow-brief') {
    $paused = false;
    $db->listen(function ($query) use (&$paused, $db) {
        if (!$paused && str_contains(strtolower($query->sql), 'agent_runs') && str_contains(strtolower($query->sql), 'exists') && str_contains(strtolower($query->sql), 'briefing_key')) {
            $paused = true;
            $db->table('a06_barrier')->insert(['name' => 'ready']);
            echo "READY\n";
            $deadline = microtime(true) + 125;
            while (!$db->table('a06_barrier')->where('name', 'resume')->exists()) {
                if (microtime(true) > $deadline) {
                    throw new \RuntimeException('Resume barrier timed out');
                }
                usleep(100000);
            }
        }
    });
    exit(\Illuminate\Support\Facades\Artisan::call('agents:briefing', ['--weekly' => ($argv[2] ?? '') === 'weekly']));
} elseif ($argv[1] === 'brief') {
    exit(\Illuminate\Support\Facades\Artisan::call('agents:briefing', ['--weekly' => ($argv[2] ?? '') === 'weekly']));
} elseif ($argv[1] === 'budget') {
    $user = \App\Models\User::firstOrFail();
    config(['cms.admin.email' => $user->email]);
    auth()->setUser($user);
    app(\App\Application\Ai\AgentDesk::class)->run('sales', 1, 7, true);
} elseif ($argv[1] === 'ready') {
    exit($db->table('a06_barrier')->where('name', 'ready')->exists() ? 0 : 1);
} elseif ($argv[1] === 'resume') {
    $db->table('a06_barrier')->insert(['name' => 'resume']);
} elseif ($argv[1] === 'clear') {
    $db->table('a06_barrier')->delete();
} elseif ($argv[1] === 'inspect') {
    echo json_encode([
        'briefings' => $db->table('agent_runs')->where('status', 'daily')->count(),
        'weekly' => $db->table('agent_runs')->where('status', 'weekly')->count(),
        'reserved' => $db->table('agent_runs')->whereNotNull('model')->count(),
        'pending' => $db->table('agent_runs')->where('status', 'pending')->count(),
    ], JSON_THROW_ON_ERROR);
}
