<?php

namespace App\Console\Commands;

use App\Application\Ai\AgentDesk;
use App\Application\Ai\AgentFacts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class AgentBriefing extends Command
{
    protected $signature = 'agents:briefing {--weekly}';

    protected $description = 'Record an internal KPI snapshot without contacting an external model';

    public function handle(AgentFacts $facts): int
    {
        AgentDesk::expireInterrupted();
        $weekly = $this->option('weekly');
        $days = $weekly ? 7 : 1;
        $period = now('Asia/Tbilisi')->startOfDay();
        if ($weekly) {
            $period->startOfWeek();
        }
        $since = $period->setTimezone(config('app.timezone'));
        $status = $weekly ? 'weekly' : 'daily';
        $done = Cache::store('database')->lock("desk:briefing:$status", 90)->get(function () use ($days, $status, $since, $facts) {
            if (DB::table('agent_runs')->where('agent', 'management')->where('status', $status)
                ->where('created_at', '>=', $since)->exists()) {
                return true;
            }

            $summary = ['days' => $days];
            foreach (['management', 'sales', 'finance', 'crm', 'marketing', 'support', 'seo'] as $role) {
                foreach ($facts->collect($role, 0, $days) as $key => $value) {
                    $summary[$role.'_'.$key] = $value;
                }
            }
            $market = DB::table('market_observations')->where('created_at', '>=', now()->subDays($days));
            $summary['observations'] = (clone $market)->count();
            $summary['promotions'] = $market->where('promotion', true)->count();

            return DB::table('agent_runs')->insert([
                'agent' => 'management', 'status' => $status, 'actor_id' => 0,
                'facts' => json_encode($summary, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return $done ? self::SUCCESS : self::FAILURE;
    }
}
