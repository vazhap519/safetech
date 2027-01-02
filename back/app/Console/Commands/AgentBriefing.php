<?php

namespace App\Console\Commands;

use App\Application\Ai\AgentDesk;
use App\Application\Ai\AgentFacts;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $status = $weekly ? 'weekly' : 'daily';
        $briefingKey = $status.':'.$period->toDateString();
        $since = $period->setTimezone(config('app.timezone'));
        $done = Cache::store('database')->lock("desk:briefing:$status", 90)->get(function () use ($days, $status, $briefingKey, $since, $facts) {
            if (DB::table('agent_runs')->where('agent', 'management')->where('status', $status)
                ->where(function ($query) use ($briefingKey, $since) {
                    $query->where('briefing_key', $briefingKey)
                        ->orWhere(fn ($legacy) => $legacy->whereNull('briefing_key')->where('created_at', '>=', $since));
                })->exists()) {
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

            try {
                return DB::table('agent_runs')->insert([
                    'agent' => 'management', 'status' => $status, 'actor_id' => 0,
                    'briefing_key' => $briefingKey,
                    'facts' => json_encode($summary, JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                if (DB::table('agent_runs')->where('briefing_key', $briefingKey)->exists()) {
                    return true;
                }

                throw $exception;
            }
        });

        return $done ? self::SUCCESS : self::FAILURE;
    }
}
