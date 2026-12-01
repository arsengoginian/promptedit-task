<?php

namespace App\Billing;

/**
 * What a generation will cost, as a range. We store and reserve the MAX charge, because
 * that is the most the user can be charged given the published token ranges.
 */
final readonly class CostEstimate
{
    public function __construct(
        public int $textTokensMin,
        public int $textTokensMax,
        public int $imageTokens,
        public int $outputTokens,
        public int $reasoningTokensMin,
        public int $reasoningTokensMax,
        public int $providerMinNanousd,
        public int $providerMaxNanousd,
        public int $chargeMinNanousd,
        public int $chargeMaxNanousd,
    ) {}

    /** Shape sent to the browser. Money as exact decimal strings. */
    public function toArray(): array
    {
        return [
            'charge_min_usd' => Money::toUsd($this->chargeMinNanousd),
            'charge_max_usd' => Money::toUsd($this->chargeMaxNanousd),
            'tokens' => [
                'text' => ['min' => $this->textTokensMin, 'max' => $this->textTokensMax],
                'image' => $this->imageTokens,
                'output' => $this->outputTokens,
                'reasoning' => ['min' => $this->reasoningTokensMin, 'max' => $this->reasoningTokensMax],
            ],
        ];
    }
}
