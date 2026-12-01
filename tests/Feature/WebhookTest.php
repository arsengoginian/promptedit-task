<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Models\CreditTransaction;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\WebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PixelforgeFixtures;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::fake(['img.pixelforge.test/*' => Http::response('PNGDATA', 200, ['Content-Type' => 'image/png'])]);
    }

    public function test_invalid_signature_is_rejected_and_nothing_is_stored(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_1', 'generation.succeeded', $this->succeededRemote($generation), 't='.time().',v1=deadbeef')
            ->assertStatus(400);

        $this->assertSame(0, WebhookEvent::count());
        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
    }

    public function test_stale_timestamps_are_rejected(): void
    {
        $generation = $this->submittedGeneration();
        $payload = $this->succeededRemote($generation);
        $body = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'generation.succeeded', 'data' => ['object' => $payload]]);
        $old = app(WebhookSignature::class)->header(time() - 301, $body);

        $this->call('POST', '/webhooks/pixelforge', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PIXELFORGE_SIGNATURE' => $old], $body)
            ->assertStatus(400);
    }

    public function test_succeeded_event_settles_the_exact_cost_and_stores_the_image(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_1', 'generation.succeeded', $this->succeededRemote($generation))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(305_510_000, $generation->provider_cost_nanousd);
        $this->assertSame(381_887_500, $generation->charged_nanousd);
        $this->assertSame('2026-11-30 10:00:20', $generation->completed_at->utc()->toDateTimeString());

        // Hold was the max estimate; the settlement gives back the difference.
        // Net spend = exactly the charge.
        $this->assertSame(5_000_000_000 - 381_887_500, $generation->user->balanceNanousd());

        $this->assertSame("generations/{$generation->id}.png", $generation->image_path);
        Storage::disk('local')->assertExists($generation->image_path);
        $this->assertNotNull(WebhookEvent::first()->processed_at);
    }

    public function test_a_duplicated_event_is_recorded_and_charged_once(): void
    {
        $generation = $this->submittedGeneration();
        $remote = $this->succeededRemote($generation);

        $this->sendWebhook('evt_1', 'generation.succeeded', $remote)->assertNoContent();
        $this->sendWebhook('evt_1', 'generation.succeeded', $remote)->assertOk();

        $this->assertSame(1, WebhookEvent::count());
        $this->assertSame(1, CreditTransaction::where('type', 'settlement')->count());
        $this->assertSame(5_000_000_000 - 381_887_500, $generation->user->balanceNanousd());
    }

    public function test_two_different_final_events_for_one_generation_settle_once(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_1', 'generation.succeeded', $this->succeededRemote($generation));
        // A redelivery with a new event id, or a conflicting late "failed", must not change the money.
        $this->sendWebhook('evt_2', 'generation.succeeded', $this->succeededRemote($generation));
        $this->sendWebhook('evt_3', 'generation.failed', $this->failedRemote($generation));

        $generation->refresh();
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(381_887_500, $generation->charged_nanousd);
        $this->assertSame(1, CreditTransaction::where('type', 'settlement')->count());
        $this->assertSame(3, WebhookEvent::count());
    }

    public function test_out_of_order_processing_event_does_not_move_status_backwards(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_2', 'generation.succeeded', $this->succeededRemote($generation));
        $this->sendWebhook('evt_1', 'generation.processing', $this->remoteGeneration([
            'status' => 'processing',
            'metadata' => ['local_generation_id' => (string) $generation->id],
        ]));

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
    }

    public function test_processing_then_succeeded_in_order(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_1', 'generation.processing', $this->remoteGeneration(['status' => 'processing']));
        $this->assertSame(GenerationStatus::Processing, $generation->fresh()->status);
        $this->assertNull($generation->fresh()->charged_nanousd);

        $this->sendWebhook('evt_2', 'generation.succeeded', $this->succeededRemote($generation));
        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
    }

    public function test_failed_generation_is_free_and_the_hold_is_refunded(): void
    {
        $generation = $this->submittedGeneration();

        $this->sendWebhook('evt_1', 'generation.failed', $this->failedRemote($generation))->assertNoContent();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->provider_cost_nanousd);
        $this->assertSame(0, $generation->charged_nanousd);
        $this->assertSame('generation_failed', $generation->error_code);
        $this->assertSame(5_000_000_000, $generation->user->balanceNanousd());
    }

    public function test_event_arriving_before_the_create_response_is_matched_by_metadata(): void
    {
        $generation = $this->submittedGeneration();
        $generation->update(['pixelforge_id' => null]); // create call hasn't returned yet

        $this->sendWebhook('evt_1', 'generation.succeeded', $this->succeededRemote($generation, ['id' => 'gen_EARLY']));

        $generation->refresh();
        $this->assertSame('gen_EARLY', $generation->pixelforge_id);
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
    }

    public function test_ping_events_are_acknowledged(): void
    {
        $body = json_encode(['id' => 'evt_ping', 'object' => 'event', 'type' => 'ping', 'data' => ['object' => null]]);

        $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => app(WebhookSignature::class)->header(time(), $body),
        ], $body)->assertNoContent();

        $this->assertNotNull(WebhookEvent::first()->processed_at);
    }
}
