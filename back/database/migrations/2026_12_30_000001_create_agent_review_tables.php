<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->string('agent', 24)->index();
            $table->unsignedBigInteger('actor_id');
            $table->string('status', 20)->index();
            $table->json('facts')->nullable();
            $table->text('draft')->nullable();
            $table->string('error_code')->nullable();
            $table->string('model')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('market_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_package_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('actor_id');
            $table->string('source', 512);
            $table->decimal('price_gel', 12, 2);
            $table->boolean('promotion');
            $table->timestamps();
            $table->index(['service_package_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('market_observations');
        Schema::dropIfExists('agent_runs');
    }
};
