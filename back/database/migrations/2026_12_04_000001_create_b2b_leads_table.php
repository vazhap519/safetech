<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('b2b_leads', function (Blueprint $table): void {
            $table->id();
            $table->string('company_name');
            $table->string('email')->unique();
            $table->string('category')->nullable()->index();
            $table->unsignedTinyInteger('step')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamp('last_sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'step', 'last_sent_at'], 'b2b_leads_outreach_due_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('b2b_leads');
    }
};
