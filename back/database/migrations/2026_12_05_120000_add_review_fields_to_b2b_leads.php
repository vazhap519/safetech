<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('b2b_leads', function (Blueprint $table): void {
            $table->string('source_url', 2048)->nullable();
            $table->string('draft_subject', 255)->nullable();
            $table->text('draft_body')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('b2b_leads', function (Blueprint $table): void {
            $table->dropColumn(['source_url', 'draft_subject', 'draft_body']);
        });
    }
};
