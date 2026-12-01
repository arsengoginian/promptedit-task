<?php

namespace Tests\Unit;

use App\Billing\CostCalculator;
use App\Billing\Money;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Services\Pixelforge\Data\Pricing;
use App\Services\Pixelforge\Data\TokenRates;
use App\Services\Pixelforge\Data\TokenUsage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CostCalculatorTest extends TestCase
{
    public static function pricingPayload(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    private function pricing(): Pricing
    {
        return Pricing::fromArray(self::pricingPayload());
    }

    public function test_docs_worked_maximum_example(): void
    {
        // high, 1536x1024, 400-char prompt, 2 reference images -> at most $0.373875000
        $estimate = (new CostCalculator)->estimate(
            $this->pricing(), str_repeat('a', 400), ImageSize::Landscape, ImageQuality::High, 2,
        );

        $this->assertSame(115, $estimate->textTokensMax);
        $this->assertSame(1530, $estimate->imageTokens);
        $this->assertSame(6450, $estimate->outputTokens);
        $this->assertSame(8000, $estimate->reasoningTokensMax);
        $this->assertSame('0.373875000', Money::toUsd($estimate->providerMaxNanousd));
        $this->assertSame('0.467343750', Money::toUsd($estimate->chargeMaxNanousd));
    }

    public function test_estimate_minimum_uses_lower_bounds(): void
    {
        $estimate = (new CostCalculator)->estimate(
            $this->pricing(), str_repeat('a', 400), ImageSize::Landscape, ImageQuality::High, 2,
        );

        // 85 text, 1530 image, 6450 output, 1000 reasoning
        // = 85*5000 + 1530*10000 + 6450*40000 + 1000*12500 nanousd
        $this->assertSame(85, $estimate->textTokensMin);
        $this->assertSame(286_225_000, $estimate->providerMinNanousd);
    }

    public function test_docs_succeeded_example_and_markup(): void
    {
        $calculator = new CostCalculator;
        $rates = new TokenRates('5.00', '10.00', '40.00', '12.50');
        $usage = TokenUsage::of(12, 765, 6450, 3184);

        $provider = $calculator->providerCost($usage, $rates);

        $this->assertSame('0.305510000', Money::toUsd($provider));
        $this->assertSame('0.381887500', Money::toUsd($calculator->withMarkup($provider)));
    }

    public function test_settlement_uses_the_generations_own_rates(): void
    {
        $calculator = new CostCalculator;
        $usage = TokenUsage::of(10, 0, 1100, 1000);

        $old = $calculator->providerCost($usage, new TokenRates('5.00', '10.00', '40.00', '12.50'));
        $new = $calculator->providerCost($usage, new TokenRates('6.00', '10.00', '50.00', '12.50'));

        $this->assertNotSame($old, $new);
        $this->assertSame(10 * 5_000 + 1100 * 40_000 + 1000 * 12_500, $old);
    }

    public function test_text_tokens_count_unicode_characters_not_bytes(): void
    {
        // 8 characters, 24 bytes in UTF-8 -> 2 base text tokens
        $estimate = (new CostCalculator)->estimate($this->pricing(), 'ԲարևԲարև', ImageSize::Square, ImageQuality::Low);

        $this->assertSame(1, $estimate->textTokensMin); // floor(2 * 0.85)
        $this->assertSame(3, $estimate->textTokensMax); // ceil(2 * 1.15)
    }

    public function test_markup_rounds_half_up_to_a_whole_nanodollar(): void
    {
        $calculator = new CostCalculator;

        $this->assertSame(0, $calculator->withMarkup(0));
        $this->assertSame(1, $calculator->withMarkup(1));   // 1.25 -> 1
        $this->assertSame(3, $calculator->withMarkup(2));   // 2.50 -> 3 (half up)
        $this->assertSame(4, $calculator->withMarkup(3));   // 3.75 -> 4
        $this->assertSame(5, $calculator->withMarkup(4));   // exact
    }

    #[DataProvider('rates')]
    public function test_rates_are_converted_exactly(string $rate, int $perToken): void
    {
        $this->assertSame($perToken, Money::perTokenFromRatePerMillion($rate));
    }

    public static function rates(): array
    {
        return [
            ['5.00', 5_000],
            ['12.50', 12_500],
            ['40', 40_000],
            ['0.125', 125],
            ['1.2500', 1_250],
        ];
    }

    public function test_rates_with_more_precision_than_a_nanodollar_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::perTokenFromRatePerMillion('0.0001');
    }

    public function test_usd_round_trip(): void
    {
        $this->assertSame(381_887_500, Money::fromUsd('0.381887500'));
        $this->assertSame('0.381887500', Money::toUsd(381_887_500));
        $this->assertSame('-1.500000000', Money::toUsd(-1_500_000_000));
        $this->assertSame(5_000_000_000, Money::fromUsd('5'));
    }
}
