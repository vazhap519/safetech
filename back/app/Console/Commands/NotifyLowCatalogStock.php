<?php

namespace App\Console\Commands;

use App\Filament\Pages\CatalogStockPage;
use App\Models\QuoteCatalogItem;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class NotifyLowCatalogStock extends Command
{
    protected $signature = 'catalog:notify-low-stock {--threshold=5 : Maximum stock quantity considered low} {--force : Send even if today\'s alert was already created}';

    protected $description = 'Notify CMS administrators about active catalog items with low or depleted stock';

    public function handle(): int
    {
        $threshold = max(0, (float) $this->option('threshold'));
        $items = QuoteCatalogItem::query()->where('is_active', true)
            ->whereNotNull('stock_quantity')->where('stock_quantity', '<=', $threshold)
            ->orderBy('stock_quantity')->orderBy('id')->get(['id', 'name', 'stock_quantity']);

        if ($items->isEmpty()) {
            $this->info('No low-stock catalog items found.');

            return self::SUCCESS;
        }

        $fingerprint = hash('sha256', $items->map(fn (QuoteCatalogItem $item): string => $item->getKey().':'.$item->stock_quantity)->implode('|'));
        $cacheKey = 'catalog-low-stock-alert:'.now()->toDateString().':'.$fingerprint;
        if (! $this->option('force') && Cache::has($cacheKey)) {
            $this->info('An identical low-stock alert was already sent today.');

            return self::SUCCESS;
        }

        $configuredAdminEmail = mb_strtolower(trim((string) config('cms.admin.email')));
        $admins = User::query()->where('is_admin', true)
            ->when($configuredAdminEmail !== '', fn ($query) => $query->whereRaw('LOWER(email) = ?', [$configuredAdminEmail]))
            ->get();

        if ($admins->isEmpty()) {
            $this->warn('No eligible CMS administrator was found.');

            return self::SUCCESS;
        }

        $depleted = $items->where('stock_quantity', '<=', 0)->count();
        $preview = $items->take(5)->map(fn (QuoteCatalogItem $item): string => "{$item->name}: {$item->stock_quantity}")->implode(' • ');
        $title = "დაბალი მარაგი — {$items->count()} პოზიცია";
        $body = ($depleted ? "ამოწურულია {$depleted}. " : '').$preview;
        $url = CatalogStockPage::getUrl(panel: 'admin');

        foreach ($admins as $admin) {
            $emailKey = $cacheKey.':email:'.$admin->getKey();
            if (! $this->option('force') && Cache::has($emailKey)) {
                continue;
            }

            Mail::raw($body."\n\n".$url, fn ($message) => $message->to($admin->email)->subject($title));
            Cache::put($emailKey, true, now()->endOfDay());

            Notification::make()
                ->title($title)
                ->body($body)
                ->warning()
                ->actions([
                    Action::make('view')->label('კრიტიკული მარაგის გახსნა')->url($url),
                ])
                ->sendToDatabase($admin);
        }
        Cache::put($cacheKey, true, now()->endOfDay());
        $this->info("Sent low-stock alert for {$items->count()} catalog items.");

        return self::SUCCESS;
    }
}
