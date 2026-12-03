<?php

namespace App\Filament\Widgets;

use App\Models\AnalyticsEvent;
use App\Models\ContactLead;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class LeadStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        /** @var array{
         *     new_leads: int,
         *     monthly_leads: int,
         *     service_views: int,
         *     unique_service_views: int,
         *     consultation_opens: int,
         *     tracked_leads: int,
         *     whatsapp_clicks: int,
         *     unique_whatsapp_clicks: int,
         *     lcp: ?float,
         *     inp: ?float,
         *     cls: ?float
         * } $metrics */
        $metrics = Cache::remember('filament:dashboard:lead-stats:v1', 60, function (): array {
            $serviceViewQuery = AnalyticsEvent::query()->serviceViews();
            $whatsAppClickQuery = AnalyticsEvent::query()->whatsAppClicks();
            $consultationOpenQuery = AnalyticsEvent::query()->forType(AnalyticsEvent::TYPE_CONSULTATION_OPEN);
            $trackedLeadQuery = AnalyticsEvent::query()->leadCreated();
            $vitals = AnalyticsEvent::query()
                ->forType(AnalyticsEvent::TYPE_WEB_VITAL)
                ->where('created_at', '>=', now()->subDays(28))
                ->latest()->limit(2500)->get(['meta'])
                ->groupBy(fn (AnalyticsEvent $event): string => (string) data_get($event->meta, 'metric'));
            $p75 = static function (string $metric) use ($vitals): ?float {
                $values = $vitals->get($metric, collect())->map(fn (AnalyticsEvent $event): float => (float) data_get($event->meta, 'value'))->sort()->values();
                if ($values->isEmpty()) {
                    return null;
                }

                return (float) $values[(int) ceil($values->count() * .75) - 1];
            };

            return [
                'new_leads' => ContactLead::query()->where('status', 'new')->count(),
                'monthly_leads' => ContactLead::query()->where('created_at', '>=', now()->startOfMonth())->count(),
                'service_views' => (clone $serviceViewQuery)->count(),
                'unique_service_views' => (clone $serviceViewQuery)->distinct()->count('visitor_hash'),
                'consultation_opens' => (clone $consultationOpenQuery)->count(),
                'tracked_leads' => (clone $trackedLeadQuery)->count(),
                'whatsapp_clicks' => (clone $whatsAppClickQuery)->count(),
                'unique_whatsapp_clicks' => (clone $whatsAppClickQuery)->distinct()->count('visitor_hash'),
                'lcp' => $p75('LCP'),
                'inp' => $p75('INP'),
                'cls' => $p75('CLS'),
            ];
        });

        return [
            Stat::make('ახალი მოთხოვნები', $metrics['new_leads'])
                ->color('warning'),
            Stat::make('ამ თვის მოთხოვნები', $metrics['monthly_leads'])
                ->description('ლიდები მიმდინარე თვეში'),
            Stat::make('სერვისების სულ ნახვები', $metrics['service_views'])
                ->color('primary'),
            Stat::make('სერვისების უნიკალური ნახვები', $metrics['unique_service_views'])
                ->description('უნიკალური ბრაუზერები')
                ->color('success'),
            Stat::make('კონსულტაციის გახსნა', $metrics['consultation_opens'])
                ->description('CTA-დან გახსნილი ფორმა')
                ->color('info'),
            Stat::make('დაფიქსირებული ლიდები', $metrics['tracked_leads'])
                ->description('analytics consent-ის მქონე მოთხოვნები')
                ->color('success'),
            Stat::make('WhatsApp დაკლიკებები', $metrics['whatsapp_clicks'])
                ->color('success'),
            Stat::make('WhatsApp უნიკალური დამკლები', $metrics['unique_whatsapp_clicks'])
                ->description('ბრაუზერები, რომლებმაც დააწკაპეს')
                ->color('info'),
            Stat::make('LCP p75 · 28 დღე', ($metrics['lcp'] !== null ? number_format($metrics['lcp']) : '—').' ms')
                ->description('რეალური მომხმარებლების RUM'),
            Stat::make('INP p75 · 28 დღე', ($metrics['inp'] !== null ? number_format($metrics['inp']) : '—').' ms')
                ->description('რეალური მომხმარებლების RUM'),
            Stat::make('CLS p75 · 28 დღე', $metrics['cls'] !== null ? number_format($metrics['cls'], 3) : '—')
                ->description('რეალური მომხმარებლების RUM'),
        ];
    }
}
