<?php

namespace Tests\Feature;

use App\Services\Pixelforge\Data\GenerationRequest;
use App\Services\Pixelforge\PixelforgeClient;
use App\Services\Pixelforge\PixelforgeException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class PixelforgeClientTest extends TestCase
{
    private function client(): PixelforgeClient
    {
        return new PixelforgeClient('https://pixelforge.test/v1', 'test-key');
    }

    private function generationPayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'gen_01TEST',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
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
            'created_at' => '2026-11-04T14:03:11Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }

    public function test_create_sends_auth_idempotency_key_and_body(): void
    {
        Http::fake(['*' => Http::response($this->generationPayload(), 202)]);

        $generation = $this->client()->createGeneration(
            new GenerationRequest('A lighthouse', metadata: ['local_id' => '7']),
            'key-123',
        );

        $this->assertSame('gen_01TEST', $generation->id);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://pixelforge.test/v1/generations'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request->hasHeader('Idempotency-Key', 'key-123')
                && $request['prompt'] === 'A lighthouse'
                && $request['metadata'] === ['local_id' => '7']
                && ! isset($request['reference_images']);
        });
    }

    public function test_it_retries_overloaded_responses_and_honors_retry_after(): void
    {
        Sleep::fake();

        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']], 503, ['Retry-After' => '2'])
            ->push($this->generationPayload(), 202),
        ]);

        $generation = $this->client()->createGeneration(new GenerationRequest('A lighthouse'), 'key-123');

        $this->assertSame('gen_01TEST', $generation->id);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_it_gives_up_after_max_attempts(): void
    {
        Sleep::fake();

        Http::fake(['*' => Http::response(
            ['error' => ['type' => 'api_error', 'code' => 'overloaded', 'message' => 'Busy']],
            503,
            ['Retry-After' => '2'],
        )]);

        try {
            $this->client()->createGeneration(new GenerationRequest('A lighthouse'), 'key-123');
            $this->fail('Expected an exception.');
        } catch (PixelforgeException $e) {
            $this->assertSame('overloaded', $e->errorCode);
        }

        Http::assertSentCount(3);
    }

    public function test_rate_limits_are_thrown_with_retry_after_without_sleeping(): void
    {
        Sleep::fake();

        Http::fake(['*' => Http::response(
            ['error' => ['type' => 'rate_limit_error', 'code' => 'concurrency_limit_exceeded', 'message' => 'Too many']],
            429,
            ['Retry-After' => '5'],
        )]);

        try {
            $this->client()->createGeneration(new GenerationRequest('A lighthouse'), 'key-123');
            $this->fail('Expected an exception.');
        } catch (PixelforgeException $e) {
            $this->assertTrue($e->isRateLimited());
            $this->assertSame(5, $e->retryAfter);
        }

        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_validation_errors_expose_param_and_are_not_retried(): void
    {
        Http::fake(['*' => Http::response(['error' => [
            'type' => 'invalid_request_error',
            'code' => 'validation_failed',
            'message' => 'The selected size is invalid.',
            'param' => 'size',
            'errors' => ['size' => ['The size must be one of: ...']],
        ]], 422)]);

        try {
            $this->client()->createGeneration(new GenerationRequest('A lighthouse'), 'key-123');
            $this->fail('Expected an exception.');
        } catch (PixelforgeException $e) {
            $this->assertTrue($e->isValidationError());
            $this->assertSame('size', $e->param);
        }

        Http::assertSentCount(1);
    }

    public function test_a_missing_api_key_fails_without_sending_anything(): void
    {
        Http::fake();

        try {
            (new PixelforgeClient('https://pixelforge.test/v1', ''))->getGeneration('gen_1');
            $this->fail('Expected an exception.');
        } catch (PixelforgeException $e) {
            $this->assertSame('invalid_api_key', $e->errorCode);
            $this->assertFalse($e->isTransient());
        }

        Http::assertNothingSent();
    }
}
