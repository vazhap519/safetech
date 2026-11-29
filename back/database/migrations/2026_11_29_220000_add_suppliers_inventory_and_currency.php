<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('contact_person')->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('quote_catalog_items', function (Blueprint $table): void {
            $table->foreignId('supplier_id')->nullable()->after('supplier')->constrained()->nullOnDelete();
            $table->string('sku')->nullable()->after('model');
            $table->char('currency', 3)->default('GEL')->after('purchase_price');
            $table->decimal('exchange_rate', 12, 6)->default(1)->after('currency');
            $table->decimal('stock_quantity', 12, 2)->nullable()->after('sale_price');
            $table->index(['supplier_id', 'is_active']);
            $table->index('sku');
        });

        Schema::table('quote_catalog_price_histories', function (Blueprint $table): void {
            $table->foreignId('supplier_id')->nullable()->after('supplier')->constrained()->nullOnDelete();
            $table->char('currency', 3)->default('GEL')->after('purchase_price');
            $table->decimal('exchange_rate', 12, 6)->default(1)->after('currency');
            $table->decimal('stock_quantity', 12, 2)->nullable()->after('sale_price');
        });

        DB::table('quote_catalog_items')->whereNotNull('supplier')->where('supplier', '<>', '')
            ->pluck('supplier')->merge(
                DB::table('quote_catalog_price_histories')->whereNotNull('supplier')->where('supplier', '<>', '')
                    ->pluck('supplier'),
            )->filter()->unique()->sort()->values()
            ->each(function ($rawName): void {
                $name = trim((string) $rawName);
                if ($name === '') {
                    return;
                }
                $supplierId = DB::table('suppliers')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
                if (! $supplierId) {
                    $supplierId = DB::table('suppliers')->insertGetId([
                        'name' => $name,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('quote_catalog_items')->where('supplier', $rawName)->update(['supplier_id' => $supplierId]);
                DB::table('quote_catalog_price_histories')->where('supplier', $rawName)->update(['supplier_id' => $supplierId]);
            });
    }

    public function down(): void
    {
        Schema::table('quote_catalog_price_histories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn(['currency', 'exchange_rate', 'stock_quantity']);
        });
        Schema::table('quote_catalog_items', function (Blueprint $table): void {
            $table->dropIndex(['supplier_id', 'is_active']);
            $table->dropIndex(['sku']);
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn(['sku', 'currency', 'exchange_rate', 'stock_quantity']);
        });
        Schema::dropIfExists('suppliers');
    }
};
