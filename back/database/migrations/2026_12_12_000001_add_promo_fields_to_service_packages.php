<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->decimal('compare_at_price', 12, 2)->nullable()->after('display_price');
            $table->unsignedTinyInteger('discount_percent')->nullable()->after('compare_at_price');
            $table->string('promo_badge', 80)->nullable()->after('discount_percent');
        });
    }

    public function down(): void
    {
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->dropColumn(['compare_at_price', 'discount_percent', 'promo_badge']);
        });
    }
};
