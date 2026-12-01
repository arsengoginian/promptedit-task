<?php

namespace App\Services\Pixelforge\Data;

/**
 * US dollars per 1M tokens, kept as exact decimal strings (e.g. "12.50").
 */
final readonly class TokenRates
{
    public function __construct(
        public string $inputTextTokens,
        public string $inputImageTokens,
        public string $outputTokens,
        public string $reasoningTokens,
    ) {}

    /** @param array<string, string> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            inputTextTokens: (string) $data['input_text_tokens'],
            inputImageTokens: (string) $data['input_image_tokens'],
            outputTokens: (string) $data['output_tokens'],
            reasoningTokens: (string) $data['reasoning_tokens'],
        );
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
