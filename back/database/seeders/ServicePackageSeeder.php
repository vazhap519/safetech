<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Orchestrates all ready-made camera kits and tiered service packages.
 *
 * Runs safely during production deployments (`scripts/deploy-production.sh`)
 * and `ProductionContentSeeder` without overwriting administrator-edited prices.
 */
final class ServicePackageSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            NeotechKitPackageSeeder::class,
            CameraPackageSeeder::class,
            ServiceTierPackageSeeder::class,
        ]);
    }
}
