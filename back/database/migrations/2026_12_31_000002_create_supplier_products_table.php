<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('external_code', 128);
            $table->string('name', 500);
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->text('description')->nullable();
            $table->string('image', 1000)->nullable();
            $table->json('gallery')->nullable();
            $table->string('product_url', 1000)->nullable();
            $table->decimal('purchase_price', 14, 2)->nullable();
            $table->decimal('retail_price', 14, 2)->nullable();
            $table->char('currency', 3)->default('GEL');
            $table->decimal('stock_quantity', 14, 2)->nullable();
            $table->string('stock_label', 64)->nullable();
            $table->boolean('stock_is_lower_bound')->default(false);
            $table->boolean('in_stock')->nullable();
            $table->boolean('by_order')->default(false);
            $table->json('warehouse_stock')->nullable();
            $table->json('category_ids')->nullable();
            $table->unsignedInteger('warranty_days')->nullable();
            $table->unsignedInteger('pack_quantity')->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('source_present')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'external_code']);
            $table->index(['supplier_id', 'is_active']);
            $table->index(['supplier_id', 'in_stock']);
            $table->index(['supplier_id', 'source_present']);
            $table->index('brand');
            $table->index('model');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_products');
    }
};
