<?php

namespace App\Services\Pixelforge;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

class PixelforgeException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = 'unknown_error',
        public readonly ?string $errorType = null,
        public readonly ?string $param = null,
        public readonly array $errors = [],
        public readonly ?int $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error');
        $error = is_array($error) ? $error : [];
        $retryAfter = $response->header('Retry-After');

        return new self(
            message: $error['message'] ?? "Pixelforge returned HTTP {$response->status()}.",
            status: $response->status(),
            errorCode: $error['code'] ?? 'unexpected_response',
            errorType: $error['type'] ?? null,
            param: $error['param'] ?? null,
            errors: $error['errors'] ?? [],
            retryAfter: is_numeric($retryAfter) ? (int) $retryAfter : null,
        );
    }

    public static function connectionFailed(ConnectionException $e): self
    {
        return new self(
            message: 'Could not reach Pixelforge: '.$e->getMessage(),
            errorCode: 'connection_failed',
            previous: $e,
        );
    }

    /** Worth retrying immediately (briefly): network trouble or a 5xx such as `overloaded`. */
    public function isTransient(): bool
    {
        return $this->status === 0 || $this->status >= 500;
    }

    /** Retry later, after `$retryAfter` seconds. Callers should release the job, not sleep. */
    public function isRateLimited(): bool
    {
        return in_array($this->errorCode, ['rate_limit_exceeded', 'concurrency_limit_exceeded'], true);
    }

    public function isDailyLimit(): bool
    {
        return $this->errorCode === 'daily_limit_exceeded';
    }

    public function isContentPolicyViolation(): bool
    {
        return $this->errorCode === 'content_policy_violation';
    }

    public function isValidationError(): bool
    {
        return $this->errorCode === 'validation_failed';
    }

    /** A message that is safe to show to end users. */
    public function userMessage(): string
    {
        return match (true) {
            $this->isContentPolicyViolation() => 'This prompt was rejected by the content policy. Please rephrase it.',
            $this->isValidationError() => $this->message,
            $this->isDailyLimit() => 'The daily generation limit has been reached. Please try again tomorrow.',
            $this->isRateLimited() => 'We are generating at capacity. Your image is queued and will start shortly.',
            $this->isTransient() => 'The image service is temporarily unavailable. Please try again in a moment.',
            default => 'Something went wrong while talking to the image service.',
        };
    }
}
