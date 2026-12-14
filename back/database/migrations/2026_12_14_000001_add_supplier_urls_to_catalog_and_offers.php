<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('quote_catalog_items', 'supplier_url')) {
            Schema::table('quote_catalog_items', function (Blueprint $table): void {
                $table->string('supplier_url', 1000)->nullable()->after('supplier');
            });
        }

        if (! Schema::hasColumn('supplier_offers', 'product_url')) {
            Schema::table('supplier_offers', function (Blueprint $table): void {
                $table->string('product_url', 1000)->nullable()->after('supplier_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('quote_catalog_items', 'supplier_url')) {
            Schema::table('quote_catalog_items', function (Blueprint $table): void {
                $table->dropColumn('supplier_url');
            });
        }

        if (Schema::hasColumn('supplier_offers', 'product_url')) {
            Schema::table('supplier_offers', function (Blueprint $table): void {
                $table->dropColumn('product_url');
            });
        }
    }
};
