<?php

namespace App\Services\Pixelforge\Data;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;

final readonly class GenerationRequest
{
    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $prompt,
        public ImageSize $size = ImageSize::Square,
        public ImageQuality $quality = ImageQuality::Medium,
        public array $referenceImages = [],
        public array $metadata = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $body = [
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'quality' => $this->quality->value,
        ];

        // Omitted when empty: an empty PHP array would serialize as [] rather than {}.
        if ($this->referenceImages !== []) {
            $body['reference_images'] = array_values($this->referenceImages);
        }

        if ($this->metadata !== []) {
            $body['metadata'] = $this->metadata;
        }

        return $body;
    }
}
