<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use App\Services\Pixelforge\WebhookSignature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Must answer within 10 seconds, so it only verifies, records and queues.
 *  - bad signature        -> 400 (Pixelforge retries; shows in its dashboard)
 *  - already seen event   -> 200, nothing else happens
 *  - new event            -> stored, job queued, 204
 */
class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, WebhookSignature $signature): Response
    {
        $rawBody = $request->getContent();

        // Verify the exact bytes we received, before parsing anything.
        if (! $signature->isValid($rawBody, $request->header('Pixelforge-Signature'))) {
            return response('Invalid signature.', 400);
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload) || ! isset($payload['id'], $payload['type'])) {
            return response('Malformed event.', 400);
        }

        try {
            $event = WebhookEvent::create([
                'event_id' => $payload['id'],
                'type' => $payload['type'],
                'generation_id' => $payload['data']['object']['id'] ?? null,
                'payload' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The unique index on event_id is the dedupe guarantee, even under concurrent deliveries.
            return response('Duplicate event ignored.', 200);
        }

        ProcessWebhookEvent::dispatch($event->id);

        return response()->noContent();
    }
}
