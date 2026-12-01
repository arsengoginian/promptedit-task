<?php

namespace App\Services\Pixelforge\Data;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;

final readonly class Pricing
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens  quality => size => tokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens  quality => range
     */
    public function __construct(
        public TokenRates $rates,
        public int $charactersPerTextToken,
        public float $textTokenVariance,
        public int $tokensPerReferenceImage,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            rates: TokenRates::fromArray($data['rates']),
            charactersPerTextToken: (int) $data['tokens']['characters_per_text_token'],
            textTokenVariance: (float) $data['tokens']['text_token_variance'],
            tokensPerReferenceImage: (int) $data['tokens']['per_reference_image'],
            outputTokens: $data['tokens']['output'],
            reasoningTokens: $data['tokens']['reasoning'],
        );
    }

    public function outputTokensFor(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    /** @return array{min: int, max: int} */
    public function reasoningRangeFor(ImageQuality $quality): array
    {
        return $this->reasoningTokens[$quality->value];
    }
}
