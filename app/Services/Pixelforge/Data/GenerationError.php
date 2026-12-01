<?php

namespace App\Services\Pixelforge\Data;

final readonly class GenerationError
{
    public function __construct(
        public string $code,
        public string $message,
    ) {}

    /** @param array<string, string> $data */
    public static function fromArray(array $data): self
    {
        return new self($data['code'], $data['message']);
    }
}
