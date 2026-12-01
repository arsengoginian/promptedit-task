<?php

namespace App\Services;

use App\Billing\CostCalculator;
use App\Billing\CreditLedger;
use App\Enums\GenerationStatus;
use App\Jobs\DownloadGeneratedImage;
use App\Models\Generation;
use App\Services\Pixelforge\Data\Generation as RemoteGeneration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies what Pixelforge tells us (create response, webhook, or poll) to our row.
 *
 * Every source goes through applyRemote(), so the rules live in one place:
 *  - status only moves forward: queued -> processing -> succeeded|failed;
 *    anything older than what we have is ignored (out-of-order / duplicate events);
 *  - the cost is settled exactly once, under a row lock, when a final state arrives;
 *  - failed generations settle at 0.
 */
class GenerationUpdater
{
    public function __construct(
        private readonly CostCalculator $calculator,
        private readonly CreditLedger $ledger,
    ) {}

    public function applyRemote(Generation $generation, RemoteGeneration $remote): Generation
    {
        $generation = DB::transaction(function () use ($generation, $remote) {
            /** @var Generation $row */
            $row = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();

            if ($row->pixelforge_id !== null && $row->pixelforge_id !== $remote->id) {
                Log::warning('Pixelforge id mismatch, ignoring update.', [
                    'generation' => $row->id, 'ours' => $row->pixelforge_id, 'theirs' => $remote->id,
                ]);

                return $row;
            }

            if ($row->pixelforge_id === null && $row->isFinal()) {
                // We gave up on submitting it, yet Pixelforge has it. Should not happen thanks to
                // idempotency keys, but if it does an operator must look at it.
                Log::critical('Update received for a generation we marked failed before submission.', [
                    'generation' => $row->id, 'pixelforge_id' => $remote->id, 'status' => $remote->status->value,
                ]);
            }

            $row->pixelforge_id ??= $remote->id;
            $row->rates ??= $remote->rates->toArray();

            if (self::rank($remote->status) > self::rank($row->status)) {
                $this->advance($row, $remote);
            }

            $row->save();

            return $row;
        });

        if ($generation->status === GenerationStatus::Succeeded && $generation->image_path === null) {
            DownloadGeneratedImage::dispatch($generation->id);
        }

        return $generation;
    }

    /** Pixelforge rejected the request (or we gave up), so nothing was created and nothing is billed. */
    public function failBeforeSubmission(Generation $generation, string $code, string $message): Generation
    {
        return DB::transaction(function () use ($generation, $code, $message) {
            /** @var Generation $row */
            $row = Generation::query()->whereKey($generation->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isFinal() || $row->pixelforge_id !== null) {
                return $row; // already accepted or finished: a later event decides
            }

            $row->status = GenerationStatus::Failed;
            $row->error_code = $code;
            $row->error_message = $message;
            $row->completed_at = now();
            $this->settle($row, providerCost: 0);
            $row->save();

            return $row;
        });
    }

    private function advance(Generation $row, RemoteGeneration $remote): void
    {
        $row->status = $remote->status;

        if ($remote->status === GenerationStatus::Succeeded) {
            $usage = $remote->usage;
            $row->input_text_tokens = $usage->inputTextTokens;
            $row->input_image_tokens = $usage->inputImageTokens;
            $row->output_tokens = $usage->outputTokens;
            $row->reasoning_tokens = $usage->reasoningTokens;
            $row->image_url = $remote->imageUrl;
            $row->image_url_expires_at = $remote->imageUrlExpiresAt;
            // Pixelforge bills on the UTC day the generation completed; keep their timestamp.
            $row->completed_at = $remote->completedAt ?? now();

            // Rates fixed at creation (the generation's own snapshot), never current pricing.
            $this->settle($row, $this->calculator->providerCost($usage, $remote->rates));
        }

        if ($remote->status === GenerationStatus::Failed) {
            $row->error_code = $remote->error?->code ?? 'generation_failed';
            $row->error_message = $remote->error?->message ?? 'The generation failed.';
            $row->completed_at = $remote->completedAt ?? now();
            $this->settle($row, providerCost: 0);
        }
    }

    /** Must be called inside a transaction holding the row lock. */
    private function settle(Generation $row, int $providerCost): void
    {
        if ($row->isSettled()) {
            return;
        }

        $row->provider_cost_nanousd = $providerCost;
        $row->charged_nanousd = $this->calculator->withMarkup($providerCost);
        $this->ledger->settle($row);
    }

    private static function rank(GenerationStatus $status): int
    {
        return match ($status) {
            GenerationStatus::Queued => 0,
            GenerationStatus::Processing => 1,
            GenerationStatus::Succeeded, GenerationStatus::Failed => 2,
        };
    }
}
