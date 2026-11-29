<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quote_catalog_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->decimal('purchase_price', 12, 2);
            $table->char('currency', 3)->default('GEL');
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->decimal('stock_quantity', 12, 2)->nullable();
            $table->decimal('minimum_order_quantity', 12, 2)->default(1);
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_preferred')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['quote_catalog_item_id', 'supplier_id']);
            $table->index(['quote_catalog_item_id', 'is_active', 'valid_until']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_offers');
    }
};
