<?php

use Database\Seeders\CanonicalLocalSeoSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Only create missing, translated Gudauri landings; never overwrite CMS edits.
        (new CanonicalLocalSeoSeeder)->seedGudauri();
    }

    public function down(): void
    {
        // Preserve any later customer-facing or editorial changes during rollback.
    }
};
