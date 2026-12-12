<?php

namespace Database\Seeders;

use App\Models\Partner;
use App\Support\CanonicalSeedTombstones;
use Illuminate\Database\Seeder;

final class PartnerBrandSeeder extends Seeder
{
    /**
     * Real hardware/equipment brands present in SafeTech's verified catalog.
     *
     * @return array<int, array{name: string, category: string, url: ?string, sort_order: int}>
     */
    public static function canonicalPartners(): array
    {
        return [
            [
                'name' => 'Hikvision',
                'category' => 'ვიდეოსამეთვალყურეო და დაშვების სისტემები',
                'url' => 'https://www.hikvision.com',
                'sort_order' => 10,
            ],
            [
                'name' => 'HiWatch',
                'category' => 'ვიდეოსამეთვალყურეო სისტემები',
                'url' => 'https://www.hikvision.com',
                'sort_order' => 20,
            ],
            [
                'name' => 'TP-Link Omada',
                'category' => 'ქსელური და Wi-Fi ინფრასტრუქტურა',
                'url' => 'https://www.tp-link.com',
                'sort_order' => 30,
            ],
            [
                'name' => 'ZKTeco',
                'category' => 'დაშვების კონტროლი და ბიომეტრია',
                'url' => 'https://www.zkteco.com',
                'sort_order' => 40,
            ],
            [
                'name' => 'CDVI',
                'category' => 'დაშვების კონტროლი და საკეტები',
                'url' => 'https://www.cdvi.com',
                'sort_order' => 50,
            ],
            [
                'name' => 'YLI Electronics',
                'category' => 'ელექტრო-მაგნიტური საკეტები',
                'url' => 'https://www.ylilock.com',
                'sort_order' => 60,
            ],
            [
                'name' => 'Soyal',
                'category' => 'დაშვების კონტროლერები',
                'url' => 'https://www.soyal.com',
                'sort_order' => 70,
            ],
            [
                'name' => 'MekasKablo',
                'category' => 'სტრუქტურირებული კაბელირება',
                'url' => 'https://www.mekaskablo.com',
                'sort_order' => 80,
            ],
            [
                'name' => 'Finen',
                'category' => 'სერვერული და ქსელური კარადები',
                'url' => null,
                'sort_order' => 90,
            ],
            [
                'name' => 'NeoTech',
                'category' => 'უსაფრთხოების აღჭურვილობის მომწოდებელი',
                'url' => 'https://shop.neotech.ge',
                'sort_order' => 100,
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function canonicalPartnerNames(): array
    {
        return array_values(array_map(
            static fn (array $item): string => $item['name'],
            self::canonicalPartners(),
        ));
    }

    public function run(): void
    {
        foreach (self::canonicalPartners() as $item) {
            if (CanonicalSeedTombstones::partnerWasDeleted($item['name'])) {
                continue;
            }

            Partner::query()->firstOrCreate(
                ['name' => $item['name']],
                [
                    'category' => $item['category'],
                    'url' => $item['url'],
                    'is_active' => true,
                    'sort_order' => $item['sort_order'],
                ],
            );
        }
    }
}
