<?php

namespace App\Http\Resources;

use App\Billing\Money;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
class GenerationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasStoredImage = $this->image_path !== null;
        $linkExpired = $this->image_url_expires_at?->isPast() ?? false;

        return [
            'id' => $this->id,
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
            'reference_images' => $this->reference_images ?? [],
            'status' => $this->status->value,
            // Accepted locally but not yet by Pixelforge (waiting for a free slot / retrying).
            'waiting_to_submit' => $this->status === GenerationStatus::Queued && $this->pixelforge_id === null,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'estimated_max_usd' => Money::toUsd($this->estimated_cost_nanousd),
            'charged_usd' => Money::toUsdOrNull($this->charged_nanousd),
            'tokens' => $this->status === GenerationStatus::Succeeded ? [
                'text' => $this->input_text_tokens,
                'image' => $this->input_image_tokens,
                'output' => $this->output_tokens,
                'reasoning' => $this->reasoning_tokens,
            ] : null,
            'image_url' => ($hasStoredImage || ($this->image_url !== null && ! $linkExpired))
                ? route('generations.image', $this->id)
                : null,
            'image_expired' => ! $hasStoredImage && $this->image_url !== null && $linkExpired,
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
