<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\GenerationUpdater;
use App\Services\Pixelforge\Data\GenerationRequest;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Creates the generation at Pixelforge.
 *
 * Safe to run any number of times: the row's idempotency key is sent on every attempt,
 * so a retry after a timeout returns the generation that was already created instead
 * of creating (and billing) a second one.
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Pixelforge allows 3 queued/processing generations per account. */
    public const MAX_IN_FLIGHT = 3;

    /** Seconds to wait before trying again when we're at the concurrency limit. */
    private const SLOT_WAIT_SECONDS = 5;

    public function __construct(public readonly int $generationId) {}

    /** Keep retrying rate-limited/overloaded submissions for a while, then give up. */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(PixelforgeClient $client, GenerationUpdater $updater): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation === null || $generation->pixelforge_id !== null || $generation->isFinal()) {
            return; // deleted, already accepted (maybe via an early webhook), or given up
        }

        // Don't spend a request we know will be rejected with concurrency_limit_exceeded.
        if (Generation::query()->inFlight()->count() >= self::MAX_IN_FLIGHT) {
            $this->release(self::SLOT_WAIT_SECONDS);

            return;
        }

        try {
            $remote = $client->createGeneration($this->requestFor($generation), $generation->idempotency_key);
        } catch (PixelforgeException $e) {
            $this->handleFailure($generation, $updater, $e);

            return;
        }

        $updater->applyRemote($generation, $remote);
    }

    private function handleFailure(Generation $generation, GenerationUpdater $updater, PixelforgeException $e): void
    {
        // 429 rate/concurrency limit: wait as long as Pixelforge says, then try again.
        if ($e->isRateLimited()) {
            $this->release($e->retryAfter ?? self::SLOT_WAIT_SECONDS);

            return;
        }

        // Still overloaded/unreachable after the client's own short retries: back off longer.
        if ($e->isTransient()) {
            $this->release(min(60, 5 * 2 ** min($this->attempts(), 4)));

            return;
        }

        // Permanent: content policy, validation, daily limit, bad API key, idempotency conflict.
        // Nothing was created, so nothing is charged.
        report($e);
        $updater->failBeforeSubmission($generation, $e->errorCode, $e->userMessage());
    }

    /** Runs when retryUntil() has passed or an unexpected exception bubbled up. */
    public function failed(?Throwable $e): void
    {
        $generation = Generation::find($this->generationId);

        if ($generation !== null) {
            app(GenerationUpdater::class)->failBeforeSubmission(
                $generation,
                'submission_failed',
                'We could not reach the image service. You were not charged; please try again.',
            );
        }
    }

    private function requestFor(Generation $generation): GenerationRequest
    {
        return new GenerationRequest(
            prompt: $generation->prompt,
            size: $generation->size,
            quality: $generation->quality,
            referenceImages: $generation->reference_images ?? [],
            // A webhook can arrive before this request returns; this lets us match it.
            metadata: ['local_generation_id' => (string) $generation->id],
        );
    }
}
