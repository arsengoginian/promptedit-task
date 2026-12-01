<?php

namespace App\Services\Pixelforge;

use App\Services\Pixelforge\Data\Generation;
use App\Services\Pixelforge\Data\GenerationRequest;
use App\Services\Pixelforge\Data\Pricing;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

class PixelforgeClient
{
    private const MAX_DELAY_MS = 10_000;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $maxAttempts = 3,
        private readonly int $timeoutSeconds = 15,
    ) {}

    /**
     * Submit a generation. The idempotency key makes retries (ours or the caller's) safe:
     * the same key and parameters always return the same generation.
     *
     * @throws PixelforgeException
     */
    public function createGeneration(GenerationRequest $request, string $idempotencyKey): Generation
    {
        $data = $this->send('POST', '/generations', [
            'json' => $request->toArray(),
        ], ['Idempotency-Key' => $idempotencyKey]);

        return Generation::fromArray($data);
    }

    /** @throws PixelforgeException */
    public function getGeneration(string $id): Generation
    {
        return Generation::fromArray($this->send('GET', "/generations/{$id}"));
    }

    /** @throws PixelforgeException */
    public function pricing(): Pricing
    {
        return Pricing::fromArray($this->pricingData());
    }

    /**
     * Raw /pricing response (plain array, safe to cache).
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    public function pricingData(): array
    {
        return $this->send('GET', '/pricing', authenticated: false);
    }

    /**
     * Per-UTC-day usage and cost for this API key (dates inclusive, max 92 days).
     * This is Pixelforge's own record of what it billed us.
     *
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    public function usage(string $startDate, string $endDate): array
    {
        return $this->send('GET', '/usage', [
            'query' => ['start_date' => $startDate, 'end_date' => $endDate],
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws PixelforgeException
     */
    private function send(string $method, string $uri, array $options = [], array $headers = [], bool $authenticated = true): array
    {
        // Checked per request (not in the constructor) so pages still render without a key.
        if ($authenticated && $this->apiKey === '') {
            throw new PixelforgeException('PIXELFORGE_API_KEY is not configured.', 401, 'invalid_api_key');
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->request($headers)->send($method, $uri, $options);

                if ($response->successful()) {
                    return (array) $response->json();
                }

                $exception = PixelforgeException::fromResponse($response);
            } catch (ConnectionException $e) {
                $exception = PixelforgeException::connectionFailed($e);
            }

            // Only transient failures are retried here. Rate limits are surfaced to the
            // caller (with retryAfter) so a queued job can release itself instead of sleeping.
            if (! $exception->isTransient() || $attempt >= $this->maxAttempts) {
                throw $exception;
            }

            Sleep::for($this->delayMs($exception, $attempt))->milliseconds();
        }
    }

    /** Honor Retry-After, then back off further on each attempt, with a little jitter. */
    private function delayMs(PixelforgeException $exception, int $attempt): int
    {
        $baseMs = ($exception->retryAfter ?? 1) * 1000;

        return min($baseMs * 2 ** ($attempt - 1), self::MAX_DELAY_MS) + random_int(0, 250);
    }

    /** @param array<string, string> $headers */
    private function request(array $headers): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->when($this->apiKey !== '', fn (PendingRequest $request) => $request->withToken($this->apiKey))
            ->withHeaders($headers)
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout($this->timeoutSeconds);
    }
}
