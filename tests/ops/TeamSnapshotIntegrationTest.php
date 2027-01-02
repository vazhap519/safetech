<?php

namespace Tests\Ops;

use App\Filament\Pages\AgentReviewPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class TeamSnapshotIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_export_renders_only_projected_metrics_and_assignments(): void
    {
        Http::fake();
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin);
        $dir = sys_get_temp_dir().'/team-'.bin2hex(random_bytes(12));
        mkdir($dir, 0700);
        try {
            $leads = ['ceo', 'cfo', 'coo', 'automation-security-engineer'];
            $names = [...$leads, ...array_map(fn ($n) => "member-$n", range(1, 16))];
            $tasks = array_fill_keys($names, (object) []);
            $tasks['member-16'] = ['completed' => 12];
            $skills = [];
            foreach (range(1, 187) as $i) {
                $skills["skill-$i"] = $names[$i % 20];
            }
            $report = [
                'version' => 1, 'scope' => 'READ_ONLY_MANAGEMENT; NO_AI; NO_TASK_EXECUTION',
                'generated_at' => '2025-02-01T12:30:00.012345+04:00',
                'ceo' => ['registry_verified' => true, 'registered_agents' => 20, 'specializations' => 187, 'orphan_tasks' => 0],
                'coo' => ['execution_allowed_by_this_tool' => false, 'task_counts_by_agent' => $tasks,
                    'unread_internal_messages_for_roles' => array_fill_keys($leads, 5)],
                'cfo' => ['paid_ai_disabled' => true, 'recorded_ai_usage_usd' => ['daily' => 0.123456, 'monthly' => 2],
                    'reservation_exposure_usd' => ['daily' => 0.3, 'monthly' => 3], 'unresolved_reservations' => 1],
                'automation-security-engineer' => ['original_stop_flags' => array_fill_keys(['STOP', 'EMAIL_STOP', 'LOCAL_STOP', 'ADS_STOP'], true)],
            ];
            file_put_contents("$dir/report", json_encode($report, JSON_THROW_ON_ERROR));
            file_put_contents("$dir/registry", json_encode(['agents' => array_fill_keys($names, ['ignored' => 'private-marker']), 'skills' => $skills], JSON_THROW_ON_ERROR));
            (new Process(['python3', '-I', base_path('../scripts/prepare-team-snapshot.py'), 'report', 'registry', 'output', '--include-metrics'], $dir))->mustRun();
            $this->assertStringNotContainsString('private-marker', file_get_contents("$dir/output"));
            config(['cms.admin.email' => $admin->email, 'cms.management_snapshot' => "$dir/output"]);
            Livewire::test(AgentReviewPage::class)->assertSee('skill-187 → member-4')
                ->assertSee('completed — 12')->assertSee('0.123456')->assertSee('0.300000')
                ->assertSee('წაუკითხავი შიდა შეტყობინებები — 5');
            $this->assertDatabaseCount('agent_runs', 0);
            Http::assertNothingSent();
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
