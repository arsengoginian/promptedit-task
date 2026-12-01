<?php

namespace Tests\Concerns;

use App\Billing\CreditLedger;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge\WebhookSignature;
use Illuminate\Testing\TestResponse;
use Tests\Unit\CostCalculatorTest;

trait PixelforgeFixtures
{
    protected function pricingPayload(): array
    {
        return CostCalculatorTest::pricingPayload();
    }

    /** A generation object as Pixelforge returns it. */
    protected function remoteGeneration(array $overrides = []): array
    {
        return array_replace([
            'id' => 'gen_01TEST',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-30T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }

    /** The docs' succeeded example: provider cost $0.305510000. */
    protected function succeededRemote(Generation $local, array $overrides = []): array
    {
        return $this->remoteGeneration(array_replace([
            'id' => $local->pixelforge_id ?? 'gen_01TEST',
            'status' => 'succeeded',
            'metadata' => ['local_generation_id' => (string) $local->id],
            'image_url' => 'https://img.pixelforge.test/gen_01TEST.png?sig=abc',
            'image_url_expires_at' => now()->addDay()->toIso8601String(),
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'started_at' => '2026-11-30T10:00:05Z',
            'completed_at' => '2026-11-30T10:00:20Z',
        ], $overrides));
    }

    protected function failedRemote(Generation $local, array $overrides = []): array
    {
        return $this->remoteGeneration(array_replace([
            'id' => $local->pixelforge_id ?? 'gen_01TEST',
            'status' => 'failed',
            'metadata' => ['local_generation_id' => (string) $local->id],
            'error' => ['code' => 'generation_failed', 'message' => 'The model could not render this.'],
            'completed_at' => '2026-11-30T10:00:20Z',
        ], $overrides));
    }

    protected function sendWebhook(string $eventId, string $type, array $generation, ?string $signature = null): TestResponse
    {
        $body = json_encode([
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'created_at' => now()->toIso8601String(),
            'data' => ['object' => $generation],
        ]);

        $signature ??= app(WebhookSignature::class)->header(time(), $body);

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $signature,
            'HTTP_PIXELFORGE_EVENT_ID' => $eventId,
            'HTTP_PIXELFORGE_EVENT_TYPE' => $type,
        ], $body);
    }

    /** A user with credits and a submitted generation that has its hold in place. */
    protected function submittedGeneration(int $estimatedNanousd = 467_343_750, int $credits = 5_000_000_000): Generation
    {
        $user = User::factory()->create();
        $ledger = app(CreditLedger::class);
        $ledger->purchase($user, $credits);

        $generation = Generation::factory()->for($user)->create([
            'pixelforge_id' => 'gen_01TEST',
            'estimated_cost_nanousd' => $estimatedNanousd,
        ]);
        $ledger->hold($generation);

        return $generation;
    }
}
