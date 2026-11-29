<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_lead_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_lead_id')->constrained()->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });

        Schema::table('contact_leads', function (Blueprint $table): void {
            $table->json('calculation_snapshot')->nullable()->after('package_snapshot');
        });

        Schema::table('service_packages', function (Blueprint $table): void {
            $table->decimal('calculated_price', 12, 2)->nullable()->after('display_price');
            $table->boolean('price_complete')->default(false)->after('calculated_price');
            $table->timestamp('price_calculated_at')->nullable()->after('price_complete');
        });
    }

    public function down(): void
    {
        Schema::table('contact_leads', function (Blueprint $table): void {
            $table->dropColumn('calculation_snapshot');
        });
        Schema::table('service_packages', function (Blueprint $table): void {
            $table->dropColumn(['calculated_price', 'price_complete', 'price_calculated_at']);
        });
        Schema::dropIfExists('contact_lead_attachments');
    }
};
