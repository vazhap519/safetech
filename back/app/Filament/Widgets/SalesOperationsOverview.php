<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\B2bOutreachSettingsPage;
use App\Filament\Pages\CatalogPriceImportPage;
use App\Filament\Resources\B2bLeadResource;
use App\Filament\Resources\EstimateResource;
use App\Filament\Resources\PartnerResource;
use App\Filament\Resources\ServicePackageResource;
use App\Filament\Resources\TestimonialResource;
use App\Models\B2bLead;
use App\Models\Estimate;
use App\Models\Partner;
use App\Models\QuoteCatalogItem;
use App\Models\ReviewInvitation;
use App\Models\ServicePackage;
use App\Models\Testimonial;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SalesOperationsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected ?string $heading = 'გაყიდვებისა და ოპერაციების სწრაფი მიმოხილვა';

    protected function getStats(): array
    {
        $metrics = Cache::remember('filament:dashboard:sales-operations:v1', 60, fn (): array => $this->collectMetrics());

        $packagesTotal = $metrics['packages_total'];
        $packagesPriced = $metrics['packages_priced'];
        $packagesPromo = $metrics['packages_promo'];
        $catalogTotal = $metrics['catalog_total'];
        $catalogPriced = $metrics['catalog_priced'];

        return [
            Stat::make('მზა კომპლექტაციები', "{$packagesPriced} / {$packagesTotal}")
                ->description(
                    $packagesPromo > 0
                        ? "ფასით შევსებული · {$packagesPromo} აქტიური აქცია"
                        : 'ფასით შევსებული · აქციები ჯერ არ არის'
                )
                ->descriptionIcon('heroicon-m-cube')
                ->color($packagesTotal > 0 && $packagesPriced === $packagesTotal ? 'success' : ($packagesPriced > 0 ? 'warning' : 'danger'))
                ->url(ServicePackageResource::getUrl('index')),

            Stat::make('კატალოგის ფასები', "{$catalogPriced} / {$catalogTotal}")
                ->description('კომპონენტები ფასით (Excel იმპორტი / ექსპორტი)')
                ->descriptionIcon('heroicon-m-table-cells')
                ->color($catalogTotal > 0 && $catalogPriced === $catalogTotal ? 'success' : 'info')
                ->url(CatalogPriceImportPage::getUrl()),

            Stat::make('შეთავაზებები (Estimates)', (string) $metrics['estimates_total'])
                ->description("{$metrics['estimates_month']} მიმდინარე თვეში")
                ->descriptionIcon('heroicon-m-document-text')
                ->color('primary')
                ->url(EstimateResource::getUrl('index')),

            Stat::make('B2B Outreach ლიდები', (string) $metrics['b2b_due_now'])
                ->description("გასაგზავნი ახლა · {$metrics['b2b_active']} აქტიური · {$metrics['b2b_replied']} უპასუხა")
                ->descriptionIcon('heroicon-m-envelope')
                ->color($metrics['b2b_bounced'] > 0 ? 'warning' : ($metrics['b2b_replied'] > 0 ? 'success' : 'info'))
                ->url($metrics['b2b_total'] > 0 ? B2bLeadResource::getUrl('index') : B2bOutreachSettingsPage::getUrl()),

            Stat::make('კლიენტების შეფასებები', (string) $metrics['testimonials_published'])
                ->description("{$metrics['review_invites_open']} ღია მოწვევა გასაგზავნად/მოსალოდნელი")
                ->descriptionIcon('heroicon-m-star')
                ->color($metrics['testimonials_published'] > 0 ? 'success' : 'warning')
                ->url(TestimonialResource::getUrl('index')),

            Stat::make('პარტნიორი ბრენდები', (string) $metrics['partners_active'])
                ->description('საიტზე გამოქვეყნებული ბრენდები')
                ->descriptionIcon('heroicon-m-building-storefront')
                ->color($metrics['partners_active'] > 0 ? 'success' : 'gray')
                ->url(PartnerResource::getUrl('index')),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function collectMetrics(): array
    {
        $metrics = [
            'packages_total' => 0,
            'packages_priced' => 0,
            'packages_promo' => 0,
            'catalog_total' => 0,
            'catalog_priced' => 0,
            'estimates_total' => 0,
            'estimates_month' => 0,
            'b2b_total' => 0,
            'b2b_active' => 0,
            'b2b_due_now' => 0,
            'b2b_replied' => 0,
            'b2b_bounced' => 0,
            'testimonials_published' => 0,
            'review_invites_open' => 0,
            'partners_active' => 0,
        ];

        try {
            if (Schema::hasTable('service_packages')) {
                $packages = ServicePackage::query()
                    ->where('is_published', true)
                    ->with(['items.catalogItem'])
                    ->get();

                $metrics['packages_total'] = $packages->count();
                foreach ($packages as $package) {
                    if ($package->display_price !== null && $package->price_status !== ServicePackage::PRICE_QUOTE) {
                        $metrics['packages_priced']++;
                    }
                    if ($package->effectiveDiscountPercent() !== null || filled($package->promo_badge)) {
                        $metrics['packages_promo']++;
                    }
                }
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('quote_catalog_items')) {
                $metrics['catalog_total'] = QuoteCatalogItem::query()->where('is_active', true)->count();
                $metrics['catalog_priced'] = QuoteCatalogItem::query()
                    ->where('is_active', true)
                    ->where(function ($query): void {
                        $query->where('sale_price', '>', 0)
                            ->orWhere('purchase_price', '>', 0);
                    })
                    ->count();
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('estimates')) {
                $metrics['estimates_total'] = Estimate::query()->count();
                $metrics['estimates_month'] = Estimate::query()
                    ->where('created_at', '>=', now()->startOfMonth())
                    ->count();
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('b2b_leads')) {
                $metrics['b2b_total'] = B2bLead::query()->count();
                $metrics['b2b_active'] = B2bLead::query()->where('status', B2bLead::STATUS_ACTIVE)->count();
                $metrics['b2b_due_now'] = B2bLead::query()->dueForOutreach()->count();
                $metrics['b2b_replied'] = B2bLead::query()->where('status', B2bLead::STATUS_REPLIED)->count();
                $metrics['b2b_bounced'] = B2bLead::query()->where('status', B2bLead::STATUS_BOUNCED)->count();
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('testimonials')) {
                $metrics['testimonials_published'] = Testimonial::query()->where('is_active', true)->count();
            }
            if (Schema::hasTable('review_invitations')) {
                $metrics['review_invites_open'] = ReviewInvitation::query()
                    ->available()
                    ->count();
            }
        } catch (Throwable) {
        }

        try {
            if (Schema::hasTable('partners')) {
                $metrics['partners_active'] = Partner::query()->where('is_active', true)->count();
            }
        } catch (Throwable) {
        }

        return $metrics;
    }
}
