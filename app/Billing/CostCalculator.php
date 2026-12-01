<?php

namespace App\Billing;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\Pricing;
use App\Services\Pixelforge\Data\TokenRates;
use App\Services\Pixelforge\Data\TokenUsage;

/**
 * Turns token counts into money. Pure integer arithmetic, no floats, no I/O.
 *
 *  provider cost = sum(tokens * per-token rate)          (exact, what Pixelforge bills us)
 *  user charge   = provider cost * 125%, rounded half up (only rounding step in the app)
 */
final class CostCalculator
{
    /** 25% markup, in basis points (1 bp = 0.01%). */
    public const MARKUP_BASIS_POINTS = 2_500;

    private const BASIS_POINTS = 10_000;

    /**
     * Up-front estimate. Output and reference-image tokens are exact; text and reasoning
     * tokens are only known after completion, so we return a min..max range.
     */
    public function estimate(
        Pricing $pricing,
        string $prompt,
        ImageSize $size,
        ImageQuality $quality,
        int $referenceImageCount = 0,
    ): CostEstimate {
        // Pixelforge counts unicode characters, not bytes.
        $characters = mb_strlen($prompt, 'UTF-8');
        $baseTextTokens = intdiv($characters + $pricing->charactersPerTextToken - 1, $pricing->charactersPerTextToken);

        // 0.15 -> 1500 bp. Converting a config ratio once is fine; money never touches a float.
        $varianceBp = (int) round($pricing->textTokenVariance * self::BASIS_POINTS);
        $textMin = intdiv($baseTextTokens * (self::BASIS_POINTS - $varianceBp), self::BASIS_POINTS);   // floor
        $textMax = self::ceilDiv($baseTextTokens * (self::BASIS_POINTS + $varianceBp), self::BASIS_POINTS);

        $imageTokens = $referenceImageCount * $pricing->tokensPerReferenceImage;
        $outputTokens = $pricing->outputTokensFor($quality, $size);
        $reasoning = $pricing->reasoningRangeFor($quality);

        $min = TokenUsage::of($textMin, $imageTokens, $outputTokens, (int) $reasoning['min']);
        $max = TokenUsage::of($textMax, $imageTokens, $outputTokens, (int) $reasoning['max']);

        $providerMin = $this->providerCost($min, $pricing->rates);
        $providerMax = $this->providerCost($max, $pricing->rates);

        return new CostEstimate(
            textTokensMin: $textMin,
            textTokensMax: $textMax,
            imageTokens: $imageTokens,
            outputTokens: $outputTokens,
            reasoningTokensMin: (int) $reasoning['min'],
            reasoningTokensMax: (int) $reasoning['max'],
            providerMinNanousd: $providerMin,
            providerMaxNanousd: $providerMax,
            chargeMinNanousd: $this->withMarkup($providerMin),
            chargeMaxNanousd: $this->withMarkup($providerMax),
        );
    }

    /** Exact provider cost of a finished generation, using the rates fixed when it was created. */
    public function providerCost(TokenUsage $usage, TokenRates $rates): int
    {
        return $usage->inputTextTokens * Money::perTokenFromRatePerMillion($rates->inputTextTokens)
            + $usage->inputImageTokens * Money::perTokenFromRatePerMillion($rates->inputImageTokens)
            + $usage->outputTokens * Money::perTokenFromRatePerMillion($rates->outputTokens)
            + $usage->reasoningTokens * Money::perTokenFromRatePerMillion($rates->reasoningTokens);
    }

    /**
     * Applied once to the total (not per token type), rounded half up to a whole nanodollar.
     * With a 25% markup the result is exact whenever the cost is a multiple of 4 nanodollars,
     * so in practice the rounding never triggers; it is here so the rule is explicit.
     */
    public function withMarkup(int $providerNanousd): int
    {
        $numerator = $providerNanousd * (self::BASIS_POINTS + self::MARKUP_BASIS_POINTS);

        return intdiv($numerator + intdiv(self::BASIS_POINTS, 2), self::BASIS_POINTS);
    }

    private static function ceilDiv(int $a, int $b): int
    {
        return intdiv($a + $b - 1, $b);
    }
}
