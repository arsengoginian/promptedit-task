<?php

namespace Database\Factories;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Generation> */
class GenerationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'idempotency_key' => (string) Str::uuid(),
            'prompt' => fake()->sentence(),
            'size' => ImageSize::Square,
            'quality' => ImageQuality::Medium,
            'reference_images' => [],
            'status' => GenerationStatus::Queued,
            'estimated_cost_nanousd' => 50_000_000,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn () => [
            'pixelforge_id' => 'gen_'.Str::upper(Str::random(26)),
        ]);
    }

    public function succeeded(): static
    {
        return $this->submitted()->state(fn () => [
            'status' => GenerationStatus::Succeeded,
            'completed_at' => now(),
            'provider_cost_nanousd' => 40_000_000,
            'charged_nanousd' => 50_000_000,
        ]);
    }

    public function failed(): static
    {
        return $this->submitted()->state(fn () => [
            'status' => GenerationStatus::Failed,
            'error_code' => 'generation_failed',
            'error_message' => 'The generation failed.',
            'completed_at' => now(),
            'provider_cost_nanousd' => 0,
            'charged_nanousd' => 0,
        ]);
    }
}
