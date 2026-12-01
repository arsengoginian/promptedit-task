<?php

namespace App\Console\Commands;

use App\Enums\GenerationStatus;
use App\Jobs\DownloadGeneratedImage;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\GenerationUpdater;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Console\Command;

/**
 * Safety net for lost webhooks (delivery isn't guaranteed). Runs every minute.
 *  1. Accepted generations stuck in queued/processing -> poll GET /generations/{id}.
 *  2. Rows never submitted (e.g. the queue was down) -> dispatch SubmitGeneration again;
 *     the idempotency key makes that safe.
 *  3. Succeeded without a stored image (download failed) -> try again.
 */
class ReconcileGenerations extends Command
{
    protected $signature = 'generations:reconcile {--limit=20 : Max API calls per run (Pixelforge allows 60/min)}';

    protected $description = 'Poll Pixelforge for generations whose webhooks have not arrived';

    public function handle(PixelforgeClient $client, GenerationUpdater $updater): int
    {
        $stuck = Generation::query()
            ->inFlight()
            ->where('updated_at', '<', now()->subMinutes(2))
            ->oldest('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($stuck as $generation) {
            try {
                $updater->applyRemote($generation, $client->getGeneration($generation->pixelforge_id));
                $generation->touch(); // don't poll the same row again next minute if still running
            } catch (PixelforgeException $e) {
                $this->warn("#{$generation->id}: {$e->errorCode}");

                if ($e->isRateLimited()) {
                    break;
                }
            }
        }

        Generation::query()
            ->whereNull('pixelforge_id')
            ->where('status', GenerationStatus::Queued)
            ->where('updated_at', '<', now()->subMinutes(5))
            ->each(function (Generation $generation) {
                $generation->touch();
                SubmitGeneration::dispatch($generation->id);
            });

        Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereNull('image_path')
            ->whereNotNull('image_url')
            ->where('image_url_expires_at', '>', now())
            ->where('updated_at', '<', now()->subMinutes(2))
            ->each(fn (Generation $generation) => DownloadGeneratedImage::dispatch($generation->id));

        $this->info("Polled {$stuck->count()} generation(s).");

        return self::SUCCESS;
    }
}
