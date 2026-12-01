<?php

namespace App\Billing;

use App\Services\Pixelforge\Data\Pricing;
use App\Services\Pixelforge\PixelforgeClient;
use Illuminate\Support\Facades\Cache;

/**
 * Current Pixelforge pricing, cached briefly so the estimate endpoint doesn't hit the API
 * on every keystroke. We cache the raw array (not the DTO) so the cache never holds
 * serialized objects that could break when the class changes.
 */
class PricingRepository
{
    private const CACHE_KEY = 'pixelforge.pricing';

    private const TTL_SECONDS = 60;

    public function __construct(private readonly PixelforgeClient $client) {}

    public function current(): Pricing
    {
        $data = Cache::remember(self::CACHE_KEY, self::TTL_SECONDS, fn () => $this->client->pricingData());

        return Pricing::fromArray($data);
    }
}
