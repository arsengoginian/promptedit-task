<?php

namespace App\Services\Pixelforge\Data;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Carbon\CarbonImmutable;

/**
 * A Pixelforge generation object. Also used for `data.object` in webhook events.
 */
final readonly class Generation
{
    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public GenerationStatus $status,
        public string $prompt,
        public ImageSize $size,
        public ImageQuality $quality,
        public array $referenceImages,
        public array $metadata,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?TokenUsage $usage,
        public TokenRates $rates,
        public ?GenerationError $error,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            status: GenerationStatus::from($data['status']),
            prompt: $data['prompt'],
            size: ImageSize::from($data['size']),
            quality: ImageQuality::from($data['quality']),
            referenceImages: $data['reference_images'] ?? [],
            metadata: $data['metadata'] ?? [],
            imageUrl: $data['image_url'] ?? null,
            imageUrlExpiresAt: self::date($data['image_url_expires_at'] ?? null),
            usage: isset($data['usage']) ? TokenUsage::fromArray($data['usage']) : null,
            rates: TokenRates::fromArray($data['rates']),
            error: isset($data['error']) ? GenerationError::fromArray($data['error']) : null,
            createdAt: CarbonImmutable::parse($data['created_at']),
            startedAt: self::date($data['started_at'] ?? null),
            completedAt: self::date($data['completed_at'] ?? null),
        );
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse($value);
    }
}
