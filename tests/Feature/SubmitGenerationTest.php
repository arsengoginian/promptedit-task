<?php

namespace Tests\Feature;

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\Concerns\PixelforgeFixtures;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    private function pending(): Generation
    {
        $generation = $this->submittedGeneration();
        $generation->update(['pixelforge_id' => null]);

        return $generation->fresh();
    }

    private function runJob(Generation $generation): SubmitGeneration
    {
        $job = (new SubmitGeneration($generation->id))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);

        return $job;
    }

    private function error(string $code, int $status, array $headers = []): array
    {
        return [['error' => ['type' => 'x', 'code' => $code, 'message' => $code]], $status, $headers];
    }

    public function test_it_submits_with_the_rows_idempotency_key_and_local_id(): void
    {
        $generation = $this->pending();
        Http::fake(['*' => Http::response($this->remoteGeneration(['id' => 'gen_NEW']), 202)]);

        $this->runJob($generation)->assertNotReleased();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Idempotency-Key', $generation->idempotency_key)
            && $request['metadata'] === ['local_generation_id' => (string) $generation->id]);

        $this->assertSame('gen_NEW', $generation->fresh()->pixelforge_id);
        $this->assertSame('5.00', $generation->fresh()->rates['input_text_tokens']);
    }

    public function test_retries_reuse_the_same_idempotency_key(): void
    {
        Sleep::fake();
        $generation = $this->pending();
        Http::fake(['*' => Http::sequence()
            ->push(...$this->error('overloaded', 503, ['Retry-After' => '2']))
            ->push($this->remoteGeneration(), 202)]);

        $this->runJob($generation);

        $keys = collect(Http::recorded())->map(fn ($pair) => $pair[0]->header('Idempotency-Key')[0])->unique();
        $this->assertCount(1, $keys);
        $this->assertSame($generation->idempotency_key, $keys->first());
    }

    public function test_concurrency_limit_releases_the_job_for_retry_after_seconds(): void
    {
        $generation = $this->pending();
        Http::fake(['*' => Http::response(...$this->error('concurrency_limit_exceeded', 429, ['Retry-After' => '5']))]);

        $this->runJob($generation)->assertReleased(5);

        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
    }

    public function test_it_waits_without_calling_the_api_when_three_generations_are_in_flight(): void
    {
        Generation::factory()->count(3)->submitted()->create(['status' => GenerationStatus::Processing]);
        $generation = $this->pending();
        Http::fake();

        $this->runJob($generation)->assertReleased(5);

        Http::assertNothingSent();
    }

    public function test_persistent_overload_backs_off_instead_of_failing(): void
    {
        Sleep::fake();
        $generation = $this->pending();
        Http::fake(['*' => Http::response(...$this->error('overloaded', 503, ['Retry-After' => '2']))]);

        $this->runJob($generation)->assertReleased();

        Http::assertSentCount(3); // the client's own capped retries
        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
    }

    public function test_content_policy_violation_fails_for_free(): void
    {
        $generation = $this->pending();
        Http::fake(['*' => Http::response(...$this->error('content_policy_violation', 400))]);

        $this->runJob($generation)->assertNotReleased();

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('content_policy_violation', $generation->error_code);
        $this->assertSame(0, $generation->charged_nanousd);
        $this->assertSame(5_000_000_000, $generation->user->balanceNanousd());
    }

    public function test_daily_limit_is_not_retried(): void
    {
        $generation = $this->pending();
        Http::fake(['*' => Http::response(...$this->error('daily_limit_exceeded', 429))]);

        $this->runJob($generation)->assertNotReleased();

        $this->assertSame('daily_limit_exceeded', $generation->fresh()->error_code);
        Http::assertSentCount(1);
    }

    public function test_giving_up_refunds_the_user(): void
    {
        $generation = $this->pending();

        (new SubmitGeneration($generation->id))->failed(null);

        $generation->refresh();
        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->charged_nanousd);
        $this->assertSame(5_000_000_000, $generation->user->balanceNanousd());
    }

    public function test_a_late_create_response_does_not_undo_an_early_webhook(): void
    {
        $generation = $this->pending();
        $this->sendWebhookWithoutImage($generation);
        Http::fake(['*' => Http::response($this->remoteGeneration(), 202)]);

        // Job already sees pixelforge_id set by the webhook, so it does nothing.
        $this->runJob($generation);

        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
    }

    private function sendWebhookWithoutImage(Generation $generation): void
    {
        Http::fake(['img.pixelforge.test/*' => Http::response('PNG')]);
        Storage::fake('local');
        $this->sendWebhook('evt_1', 'generation.succeeded', $this->succeededRemote($generation))->assertNoContent();
    }
}
