<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Append-only ledger. A user's balance is SUM(amount_nanousd); rows are never updated.
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16); // purchase | hold | settlement
            // Signed: purchases and refunds are positive, holds are negative.
            $table->bigInteger('amount_nanousd');
            $table->string('description');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            // At most one hold and one settlement per generation: a second settlement
            // attempt fails at the database level, so a user can never be charged twice.
            $table->unique(['generation_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};
