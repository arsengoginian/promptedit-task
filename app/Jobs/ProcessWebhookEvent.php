<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Services\GenerationUpdater;
use App\Services\Pixelforge\Data\Generation as RemoteGeneration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Applies a stored (already verified and deduplicated) webhook event.
 * Running it twice is harmless: GenerationUpdater ignores stale/duplicate states.
 */
class ProcessWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [5, 15, 60, 300];

    public function __construct(public readonly int $webhookEventId) {}

    public function handle(GenerationUpdater $updater): void
    {
        $event = WebhookEvent::find($this->webhookEventId);

        if ($event === null || $event->processed_at !== null) {
            return;
        }

        if (str_starts_with($event->type, 'generation.')) {
            $remote = RemoteGeneration::fromArray($event->payload['data']['object']);
            $generation = self::findLocal($remote);

            if ($generation === null) {
                Log::warning('Webhook for an unknown generation.', ['event' => $event->event_id, 'generation' => $remote->id]);
            } else {
                $updater->applyRemote($generation, $remote);
            }
        }

        $event->forceFill(['processed_at' => now()])->save();
    }

    /** By our own id from metadata first (works even before the create call returned), then by theirs. */
    public static function findLocal(RemoteGeneration $remote): ?Generation
    {
        $localId = $remote->metadata['local_generation_id'] ?? null;

        if ($localId !== null && ctype_digit((string) $localId)) {
            $generation = Generation::find((int) $localId);

            if ($generation !== null && ($generation->pixelforge_id === null || $generation->pixelforge_id === $remote->id)) {
                return $generation;
            }
        }

        return Generation::query()->where('pixelforge_id', $remote->id)->first();
    }
}
