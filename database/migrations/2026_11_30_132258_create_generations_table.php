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
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Sent as the Idempotency-Key header; generated once per row, reused on every retry.
            $table->uuid('idempotency_key')->unique();
            // Null until Pixelforge accepts the request.
            $table->string('pixelforge_id')->nullable()->unique();

            // Request
            $table->text('prompt');
            $table->string('size', 16);
            $table->string('quality', 16);
            $table->json('reference_images')->nullable();

            // Lifecycle: queued | processing | succeeded | failed
            $table->string('status', 16)->default('queued')->index();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            // Result (image_url expires 24h after completion, so we keep our own copy)
            $table->string('image_path')->nullable();
            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            // Final token usage, known only once the generation completes
            $table->unsignedBigInteger('input_text_tokens')->nullable();
            $table->unsignedBigInteger('input_image_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('reasoning_tokens')->nullable();
            // Snapshot of the per-1M-token rates (exact decimal strings) the cost was based on
            $table->json('rates')->nullable();

            // Money, in nanodollars (1 USD = 1_000_000_000). Null until settled.
            $table->unsignedBigInteger('estimated_cost_nanousd');
            $table->unsignedBigInteger('provider_cost_nanousd')->nullable();
            $table->unsignedBigInteger('charged_nanousd')->nullable();

            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
