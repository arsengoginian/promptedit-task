<?php

namespace App\Services\Pixelforge\Data;

final readonly class TokenUsage
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public int $totalTokens,
    ) {}

    /** Build a usage from its parts (total is derived). Used for cost estimates. */
    public static function of(int $text, int $image, int $output, int $reasoning): self
    {
        return new self($text, $image, $output, $reasoning, $text + $image + $output + $reasoning);
    }

    /** @param array<string, int> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            inputTextTokens: (int) $data['input_text_tokens'],
            inputImageTokens: (int) $data['input_image_tokens'],
            outputTokens: (int) $data['output_tokens'],
            reasoningTokens: (int) $data['reasoning_tokens'],
            totalTokens: (int) $data['total_tokens'],
        );
    }
}
