<?php

namespace App\Services\Pixelforge;

/**
 * Verifies `Pixelforge-Signature: t=<unix ts>,v1=<hex hmac>`.
 * The HMAC-SHA256 is over "<ts>.<raw body>", keyed with the whsec_ secret.
 */
class WebhookSignature
{
    public const TOLERANCE_SECONDS = 300;

    public function __construct(private readonly string $secret) {}

    public function isValid(string $rawBody, ?string $header, ?int $now = null): bool
    {
        if ($this->secret === '' || $header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value; // more than one during secret rotation
            }
        }

        // Replay protection: old (or far-future) timestamps are rejected.
        if ($timestamp === null || abs(($now ?? time()) - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = $this->sign($timestamp, $rawBody);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) { // constant-time
                return true;
            }
        }

        return false;
    }

    public function sign(int $timestamp, string $rawBody): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$rawBody, $this->secret);
    }

    /** Builds a full header value. Used by tests. */
    public function header(int $timestamp, string $rawBody): string
    {
        return 't='.$timestamp.',v1='.$this->sign($timestamp, $rawBody);
    }
}
