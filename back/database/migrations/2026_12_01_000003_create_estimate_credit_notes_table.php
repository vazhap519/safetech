<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimate_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('estimate_id')->constrained()->cascadeOnDelete();
            $table->string('credit_note_number')->unique();
            $table->decimal('amount', 12, 2);
            $table->string('status', 24)->default('issued')->index();
            $table->text('reason');
            $table->timestamp('issued_at');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['estimate_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_credit_notes');
    }
};
