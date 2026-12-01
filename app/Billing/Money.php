<?php

namespace App\Billing;

use InvalidArgumentException;

/**
 * All money in this app is an integer number of nanodollars (1 USD = 1_000_000_000).
 *
 * Pixelforge prices tokens per 1M, so the price of ONE token is rate / 1_000_000 USD
 * = rate * 1_000 nanodollars. That is exact as long as the rate has at most 3 decimals,
 * which every published rate has. Anything more precise is rejected instead of rounded.
 */
final class Money
{
    public const NANOS_PER_USD = 1_000_000_000;

    /** "12.50" (USD per 1M tokens) -> 12_500 (nanodollars per token). */
    public static function perTokenFromRatePerMillion(string $rate): int
    {
        if (! preg_match('/^(\d+)(?:\.(\d{1,3})0*)?$/', trim($rate), $m)) {
            throw new InvalidArgumentException("Unsupported token rate [{$rate}]: expected a decimal with at most 3 significant decimals.");
        }

        $fraction = str_pad($m[2] ?? '', 3, '0');

        return (int) $m[1] * 1_000 + (int) $fraction;
    }

    /** "0.381887500" -> 381_887_500. Accepts up to 9 decimals (what /v1/usage returns). */
    public static function fromUsd(string $usd): int
    {
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,9}))?$/', trim($usd), $m)) {
            throw new InvalidArgumentException("Invalid USD amount [{$usd}].");
        }

        $nanos = (int) $m[2] * self::NANOS_PER_USD + (int) str_pad($m[3] ?? '', 9, '0');

        return $m[1] === '-' ? -$nanos : $nanos;
    }

    /** 381_887_500 -> "0.381887500" (exact, 9 decimals, same format as Pixelforge). */
    public static function toUsd(int $nanos): string
    {
        $sign = $nanos < 0 ? '-' : '';
        $abs = abs($nanos);

        return sprintf('%s%d.%09d', $sign, intdiv($abs, self::NANOS_PER_USD), $abs % self::NANOS_PER_USD);
    }

    /** Same as toUsd() but for nullable values (unsettled amounts). */
    public static function toUsdOrNull(?int $nanos): ?string
    {
        return $nanos === null ? null : self::toUsd($nanos);
    }
}
