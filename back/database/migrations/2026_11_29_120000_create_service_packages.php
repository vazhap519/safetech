<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('translations')->nullable();
            $table->string('price_status', 16)->default('quote');
            $table->decimal('display_price', 12, 2)->nullable();
            $table->char('currency', 3)->default('GEL');
            $table->json('inclusions')->nullable();
            $table->text('warranty')->nullable();
            $table->string('availability')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('noindex')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->timestamps();

            $table->index(['service_id', 'is_published', 'sort_order']);
        });

        Schema::create('service_package_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_package_id')->constrained('service_packages')->cascadeOnDelete();
            $table->foreignId('quote_catalog_item_id')->constrained('quote_catalog_items')->restrictOnDelete();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->string('unit', 24)->default('pcs');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['service_package_id', 'quote_catalog_item_id'], 'service_package_catalog_unique');
        });

        Schema::table('contact_leads', function (Blueprint $table): void {
            $table->foreignId('service_package_id')
                ->nullable()
                ->after('service_slug')
                ->constrained('service_packages')
                ->nullOnDelete();
            $table->json('package_snapshot')->nullable()->after('details');
        });
    }

    public function down(): void
    {
        Schema::table('contact_leads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('service_package_id');
            $table->dropColumn('package_snapshot');
        });
        Schema::dropIfExists('service_package_items');
        Schema::dropIfExists('service_packages');
    }
};
