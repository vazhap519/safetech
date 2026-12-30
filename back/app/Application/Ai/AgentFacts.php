<?php

namespace App\Application\Ai;

use App\Models\AnalyticsEvent;
use App\Models\CameraPlan;
use App\Models\ContactLead;
use App\Models\Estimate;
use App\Models\QuoteCatalogItem;
use App\Models\SeoPage;
use App\Models\ServicePackage;
use App\Models\SupplierOffer;
use App\Support\Calculators\CctvCompatibilityService;
use App\Support\Calculators\CctvEngineeringCalculator;
use App\Support\Seo\SeoAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AgentFacts
{
    // Only numeric facts leave this layer. Never include messages, names, URLs or supplier links.
    public function collect(string $role, int $selection, int $days, ?int $planId = null): array
    {
        $since = now()->subDays($days);
        $leads = ContactLead::where('created_at', '>=', $since);
        $events = AnalyticsEvent::where('created_at', '>=', $since);
        $runs = DB::table('agent_runs')->where('created_at', '>=', $since);
        $estimates = Estimate::where('created_at', '>=', $since);

        $items = QuoteCatalogItem::where('is_active', true);
        $offers = SupplierOffer::where('is_active', true);

        return match ($role) {
            'inventory' => ['depleted' => $items->clone()->where('stock_quantity', '<=', 0)->count(), 'low' => $items->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', 5)->count()],
            'procurement' => ['shortages_without_offer' => $items->where('stock_quantity', '<=', 5)->whereDoesntHave('supplierOffers', fn ($q) => $q->available())->count()],
            'supplier' => ['expired_offers' => $offers->clone()->whereDate('valid_until', '<', today())->count(), 'expiring_week' => $offers->whereDate('valid_until', '>=', today())->whereDate('valid_until', '<=', today()->addWeek())->count()],
            'pricing' => ['missing_cost' => $items->clone()->where(fn ($q) => $q->whereNull('purchase_price')->orWhere('purchase_price', '<=', 0))->count(), 'no_explicit_retail' => $items->where(fn ($q) => $q->whereNull('sale_price')->orWhere('sale_price', '<=', 0))->count()],
            'catalog' => ['missing_sku' => $items->clone()->where(fn ($q) => $q->whereNull('sku')->orWhere('sku', ''))->count(), 'uncounted' => $items->whereNull('stock_quantity')->count()],
            'warranty' => ['unspecified_months' => $items->whereNull('warranty_months')->count(), 'open_warranty_cases' => DB::table('agent_followups')->where('kind', 'warranty')->whereNull('completed_at')->count()],
            'packages' => ['empty_packages' => ServicePackage::doesntHave('items')->count(), 'with_components' => ServicePackage::has('items')->count()],
            'planning' => ['consented_plans' => CameraPlan::whereNotNull('privacy_accepted_at')->where('created_at', '>=', $since)->count()],
            'knowledge' => ['new_candidates' => DB::table('ai_knowledge_candidates')->where('created_at', '>=', $since)->count(), 'approved_items' => DB::table('ai_knowledge_items')->where('status', 'approved')->count()],
            'quality' => ['rejected_runs' => $runs->where('status', 'rejected')->count(), 'pending_over_day' => DB::table('agent_runs')->where('status', 'pending')->where('created_at', '<', now()->subDay())->count()],
            'sales' => ['priority_unassigned' => $this->inbox('sales')->where('priority', 'high')->count(),
                'new_leads' => (clone $leads)->where('status', 'new')->count(),
                'with_estimate' => (clone $leads)->has('estimates')->count(),
                'with_package' => $leads->whereNotNull('service_package_id')->count()],
            'technical' => $this->engineering($selection, $planId),
            'quotation' => $this->quote(ServicePackage::findOrFail($selection)),
            'finance' => $this->finance($estimates),
            'marketing' => ['unique_viewers' => (clone $events)->serviceViews()->distinct()->count('visitor_hash'),
                'phone_clicks' => (clone $events)->forType(AnalyticsEvent::TYPE_PHONE_CLICK)->count(),
                'consultations_opened' => (clone $events)->forType(AnalyticsEvent::TYPE_CONSULTATION_OPEN)->count(),
                'previous_service_views' => AnalyticsEvent::serviceViews()->where('created_at', '>=', $since->copy()->subDays($days))->where('created_at', '<', $since)->count(),
                'service_views' => (clone $events)->serviceViews()->count(),
                'whatsapp_clicks' => (clone $events)->whatsAppClicks()->count(),
                'lead_events' => $events->leadCreated()->count()],
            'seo' => $this->seo(),
            'competitor' => $this->market(ServicePackage::findOrFail($selection), $days),
            'crm' => ['unassigned_open_leads' => $this->inbox('crm')->count(),
                'overdue_followups' => DB::table('agent_followups')->whereNull('completed_at')->where('due_at', '<', now())->count(),
                'unanswered_over_24h' => ContactLead::where('status', 'new')->where('created_at', '<', now()->subDay())->count(),
                'lost' => (clone $leads)->where('status', 'lost')->count(),
                'without_estimate' => $leads->doesntHave('estimates')->count()],
            'support' => ['warranty_mentions' => $this->mentions(self::WARRANTY, $days),
                'repair_mentions' => $this->mentions(self::REPAIR, $days),
                'pending_support' => $this->inbox('support')->count(),
                'open_escalations' => DB::table('agent_followups')->whereNull('completed_at')->where('kind', 'escalation')->count()],
            'management' => ['leads' => $leads->count(), 'estimates' => $estimates->count(),
                'failed_runs' => (clone $runs)->where('status', 'failed')->count(),
                'pending_reviews' => (clone $runs)->where('status', 'pending')->count(),
                'approved' => $runs->where('status', 'approved')->count()],
        };
    }

    private function seo(): array
    {
        $facts = ['pages' => 0, 'noindex' => 0, 'missing_title' => 0, 'missing_description' => 0,
            'missing_keywords' => 0, 'pages_with_issues' => 0];
        $score = 0;
        foreach (SeoPage::query()->lazyById(100) as $page) {
            $state = $page->only(['key', 'slug', 'title', 'description', 'keywords', 'schema_type', 'schema', 'noindex', 'translations']);
            $report = SeoAudit::analyze($state);
            $facts['pages']++;
            $facts['noindex'] += (int) $page->noindex;
            $facts['missing_title'] += (int) blank($page->title);
            $facts['missing_description'] += (int) blank($page->description);
            $facts['missing_keywords'] += (int) blank(array_filter($page->keywords_list, 'filled'));
            $facts['pages_with_issues'] += (int) filled($report['issues']);
            $score += $report['score'];
        }

        return $facts + ['average_admin_seo_score' => $facts['pages'] ? round($score / $facts['pages'], 1) : null];
    }

    private function finance(Builder $estimates): array
    {
        $facts = ['estimates' => 0, 'excluded_cancelled_or_credited' => 0, 'non_profitable' => 0,
            'unverified_invoices' => 0, 'overdue' => 0, 'unknown_profit' => 0];
        $cents = ['cost' => 0, 'estimated_profit' => 0, 'payments' => 0, 'issued_credits' => 0, 'outstanding' => 0];
        $today = now('Asia/Tbilisi')->toDateString();
        $rows = $estimates->select(['id', 'payment_status', 'due_date', 'cost_total', 'profit_total', 'final_total',
            'calculation', 'vat_amount', 'vat_rate', 'vat_included'])
            ->with(['payments:id,estimate_id,amount', 'creditNotes:id,estimate_id,status,amount'])->lazyById(100);
        foreach ($rows as $row) {
            if (in_array($row->payment_status, ['cancelled', 'credited'], true)) {
                $facts['excluded_cancelled_or_credited']++;

                continue;
            }
            $facts['estimates']++;
            $facts['unknown_profit'] += (int) ($row->profit_total === null);
            $facts['non_profitable'] += (int) ($row->profit_total !== null && $row->profit_total <= 0);
            $facts['unverified_invoices'] += (int) $row->hasInvalidInvoice();
            $due = $row->balanceDue();
            $facts['overdue'] += (int) ($due > 0 && $row->due_date && $row->due_date->toDateString() < $today);
            foreach (['cost' => $row->cost_total, 'estimated_profit' => $row->profit_total,
                'payments' => $row->paidAmount(), 'issued_credits' => $row->creditedAmount(), 'outstanding' => $due] as $key => $amount) {
                $cents[$key] += (int) round((float) $amount * 100);
            }
        }

        return $facts + array_map(fn (int $value) => $value / 100, $cents);
    }

    private const WARRANTY = ['გარანტ', 'warranty', 'гарант'];

    private const REPAIR = ['შეკეთ', 'repair', 'ремонт'];

    public function inbox(string $role): Builder
    {
        $query = ContactLead::query()->whereIn('status', ['new', 'contacted', 'qualified'])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('agent_followups')
                ->whereColumn('agent_followups.contact_lead_id', 'contact_leads.id')->whereNull('completed_at'));

        $items = QuoteCatalogItem::where('is_active', true);
        $offers = SupplierOffer::where('is_active', true);

        return match ($role) {
            'inventory' => ['depleted' => $items->clone()->where('stock_quantity', '<=', 0)->count(), 'low' => $items->where('stock_quantity', '>', 0)->where('stock_quantity', '<=', 5)->count()],
            'procurement' => ['shortages_without_offer' => $items->where('stock_quantity', '<=', 5)->whereDoesntHave('supplierOffers', fn ($q) => $q->available())->count()],
            'supplier' => ['expired_offers' => $offers->clone()->whereDate('valid_until', '<', today())->count(), 'expiring_week' => $offers->whereDate('valid_until', '>=', today())->whereDate('valid_until', '<=', today()->addWeek())->count()],
            'pricing' => ['missing_cost' => $items->clone()->where(fn ($q) => $q->whereNull('purchase_price')->orWhere('purchase_price', '<=', 0))->count(), 'no_explicit_retail' => $items->where(fn ($q) => $q->whereNull('sale_price')->orWhere('sale_price', '<=', 0))->count()],
            'catalog' => ['missing_sku' => $items->clone()->where(fn ($q) => $q->whereNull('sku')->orWhere('sku', ''))->count(), 'uncounted' => $items->whereNull('stock_quantity')->count()],
            'warranty' => ['unspecified_months' => $items->whereNull('warranty_months')->count(), 'open_warranty_cases' => DB::table('agent_followups')->where('kind', 'warranty')->whereNull('completed_at')->count()],
            'packages' => ['empty_packages' => ServicePackage::doesntHave('items')->count(), 'with_components' => ServicePackage::has('items')->count()],
            'planning' => ['consented_plans' => CameraPlan::whereNotNull('privacy_accepted_at')->where('created_at', '>=', $since)->count()],
            'knowledge' => ['new_candidates' => DB::table('ai_knowledge_candidates')->where('created_at', '>=', $since)->count(), 'approved_items' => DB::table('ai_knowledge_items')->where('status', 'approved')->count()],
            'quality' => ['rejected_runs' => $runs->where('status', 'rejected')->count(), 'pending_over_day' => DB::table('agent_runs')->where('status', 'pending')->where('created_at', '<', now()->subDay())->count()],
            'sales' => $query->where('status', 'new'),
            'support' => $query->where(function ($q) {
                foreach ([...self::WARRANTY, ...self::REPAIR] as $word) {
                    $q->orWhere('message', 'like', "%{$word}%");
                }
            }),
            'crm' => $query,
            default => throw new \InvalidArgumentException,
        };
    }

    public function suggestedKind(ContactLead $lead): string
    {
        $message = mb_strtolower((string) $lead->message);

        return match (true) {
            Str::contains($message, self::WARRANTY) => 'warranty',
            Str::contains($message, self::REPAIR) => 'repair',
            default => 'followup',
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

    private function engineering(int $count, ?int $planId): array
    {
        $calculator = app(CctvEngineeringCalculator::class);
        $days = 14;
        if ($planId !== null) {
            $layout = CameraPlan::whereNotNull('privacy_accepted_at')->findOrFail($planId, ['layout'])->layout;
            validator($layout, ['cameras' => 'required|array|min:1|max:128', 'recordingDays' => 'sometimes|integer|between:1,365'])->validate();
            $days = (int) ($layout['recordingDays'] ?? 30);
            $result = $calculator->calculatePlan($layout);
        } else {
            $result = $calculator->calculate([
                'days' => 14, 'groups' => [['count' => $count, 'codec' => 'h265', 'fps' => 15]],
            ]);
        }
        $match = app(CctvCompatibilityService::class)->evaluate($result);

        return ['cameras' => $result['camera_count'], 'storage_days' => $days, 'peak_mbps' => $result['video_peak_mbps'],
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

        $fixed = $package->price_status === ServicePackage::PRICE_FIXED ? (float) $package->display_price : null;
        if ($fixed !== null && $fixed <= 0) {
            return ['incomplete' => 1];
        }
        $basis = $fixed ?? $summary['total'];
        $cost = round($cost, 2);

        return ['fixed_offer_gel' => $fixed, 'loss_warning' => $known ? (int) ($basis < $cost) : null,
            'lines' => $package->items->count(), 'equipment_gel' => $parts['equipmentTotal'],
            'labor_listed' => (int) $parts['hasLaborItems'], 'labor_gel' => $parts['laborTotal'],
            'component_total_gel' => $summary['total'],
            'gross_margin_percent' => $known && $basis > 0 ? round(100 * (1 - $cost / $basis), 2) : null];
    }

    private function market(ServicePackage $package, int $days): array
    {
        $since = now()->subDays($days);
        $all = DB::table('market_observations')->where('service_package_id', $package->id);
        $previous = (clone $all)->where('created_at', '>=', $since->copy()->subDays($days))->where('created_at', '<', $since)->min('price_gel');
        $rows = $all->where('created_at', '>=', $since);
        $min = (clone $rows)->min('price_gel');

        return ['previous_lowest_gel' => $previous === null ? null : (float) $previous,
            'lowest_delta_gel' => $min === null || $previous === null ? null : round($min - $previous, 2),
            'distinct_sources' => (clone $rows)->distinct()->count('source'),
            'observations' => (clone $rows)->count(), 'lowest_gel' => $min === null ? null : (float) $min,
            'promotions' => $rows->where('promotion', true)->count(),
            'our_display_gel' => $package->currency === 'GEL' && $package->price_status !== ServicePackage::PRICE_QUOTE && $package->display_price > 0 ? (float) $package->display_price : null];
    }
}
