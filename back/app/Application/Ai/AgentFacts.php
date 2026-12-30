<?php

namespace App\Application\Ai;

use App\Models\AnalyticsEvent;
use App\Models\ContactLead;
use App\Models\Estimate;
use App\Models\SeoPage;
use App\Models\ServicePackage;
use App\Support\Calculators\CctvCompatibilityService;
use App\Support\Calculators\CctvEngineeringCalculator;
use Illuminate\Support\Facades\DB;

final class AgentFacts
{
    // Only numeric facts leave this layer. Never include messages, names, URLs or supplier links.
    public function collect(string $role, int $selection, int $days): array
    {
        $since = now()->subDays($days);
        $leads = ContactLead::where('created_at', '>=', $since);
        $events = AnalyticsEvent::where('created_at', '>=', $since);
        $runs = DB::table('agent_runs')->where('created_at', '>=', $since);
        $estimates = Estimate::where('created_at', '>=', $since);

        return match ($role) {
            'sales' => ['new_leads' => (clone $leads)->where('status', 'new')->count(),
                'with_estimate' => (clone $leads)->has('estimates')->count(),
                'with_package' => $leads->whereNotNull('service_package_id')->count()],
            'technical' => $this->engineering($selection),
            'quotation' => $this->quote(ServicePackage::findOrFail($selection)),
            'finance' => ['estimates' => (clone $estimates)->count(),
                'non_profitable' => (clone $estimates)->where('profit_total', '<=', 0)->count(),
                'cost' => (float) (clone $estimates)->sum('cost_total'),
                'estimated_profit' => (float) $estimates->sum('profit_total')],
            'marketing' => ['service_views' => (clone $events)->serviceViews()->count(),
                'whatsapp_clicks' => (clone $events)->whatsAppClicks()->count(),
                'lead_events' => $events->leadCreated()->count()],
            'seo' => ['pages' => SeoPage::count(), 'noindex' => SeoPage::where('noindex', true)->count(),
                'missing_description' => SeoPage::whereNull('description')->orWhere('description', '')->count(),
                'missing_title' => SeoPage::whereNull('title')->orWhere('title', '')->count()],
            'competitor' => $this->market(ServicePackage::findOrFail($selection), $days),
            'crm' => ['overdue_followups' => DB::table('agent_followups')->whereNull('completed_at')->where('due_at', '<', now())->count(),
                'unanswered_over_24h' => ContactLead::where('status', 'new')->where('created_at', '<', now()->subDay())->count(),
                'lost' => (clone $leads)->where('status', 'lost')->count(),
                'without_estimate' => $leads->doesntHave('estimates')->count()],
            'support' => ['warranty_mentions' => $this->mentions(['გარანტ', 'warranty', 'гарант'], $days),
                'repair_mentions' => $this->mentions(['შეკეთ', 'repair', 'ремонт'], $days)],
            'management' => ['leads' => $leads->count(), 'estimates' => $estimates->count(),
                'failed_runs' => (clone $runs)->where('status', 'failed')->count(),
                'pending_reviews' => (clone $runs)->where('status', 'pending')->count(),
                'approved' => $runs->where('status', 'approved')->count()],
        };
    }

    private function mentions(array $words, int $days): int
    {
        return ContactLead::where('created_at', '>=', now()->subDays($days))
            ->where(function ($query) use ($words) {
                foreach ($words as $word) {
                    $query->orWhere('message', 'like', "%{$word}%");
                }
            })->count();
    }

    private function engineering(int $count): array
    {
        $result = app(CctvEngineeringCalculator::class)->calculate([
            'days' => 14, 'groups' => [['count' => $count, 'codec' => 'h265', 'fps' => 15]],
        ]);
        $match = app(CctvCompatibilityService::class)->evaluate($result);

        return ['cameras' => $count, 'storage_days' => 14, 'peak_mbps' => $result['video_peak_mbps'],
            'storage_tb' => $result['storage_required_tb'], 'poe_watts' => $result['poe_budget_watts'],
            'recorder_options' => count($match['compatible_recorders']),
            'failed_checks' => collect($match['tests'])->where('status', 'FAIL')->count()];
    }

    private function quote(ServicePackage $package): array
    {
        $summary = $package->pricingSummary();
        $parts = $package->pricingBreakdown();
        $cost = 0;
        $known = true;
        foreach ($package->items as $line) {
            $item = $line->catalogItem;
            if (! $item?->is_active || $line->quantity <= 0 || ! $summary['complete'] || $package->currency !== 'GEL') {
                return ['incomplete' => 1];
            }
            $known = $known && $item->purchase_price > 0 && $item->exchange_rate > 0;
            $cost += $line->quantity * $item->purchase_price * $item->exchange_rate;
        }
        if (! $summary['complete']) {
            return ['incomplete' => 1];
        }

        return ['lines' => $package->items->count(), 'equipment_gel' => $parts['equipmentTotal'],
            'labor_listed' => (int) $parts['hasLaborItems'], 'labor_gel' => $parts['laborTotal'],
            'component_total_gel' => $summary['total'],
            'gross_margin_percent' => $known && $summary['total'] > 0 ? round(100 * (1 - $cost / $summary['total']), 2) : null];
    }

    private function market(ServicePackage $package, int $days): array
    {
        $rows = DB::table('market_observations')->where('service_package_id', $package->id)
            ->where('created_at', '>=', now()->subDays($days));
        $min = (clone $rows)->min('price_gel');

        return ['observations' => (clone $rows)->count(), 'lowest_gel' => $min === null ? null : (float) $min,
            'promotions' => $rows->where('promotion', true)->count(),
            'our_display_gel' => $package->currency === 'GEL' && $package->price_status !== ServicePackage::PRICE_QUOTE && $package->display_price > 0 ? (float) $package->display_price : null];
    }
}
