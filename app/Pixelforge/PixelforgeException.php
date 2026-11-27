<?php

namespace App\Pixelforge;

use RuntimeException;

/**
 * An error response from Pixelforge, or a connection failure (status 0).
 */
class PixelforgeException extends RuntimeException
{
    /** Codes that mean "nothing was created, try again later". */
    private const RETRYABLE_CODES = ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded'];

    public function __construct(
        public readonly int $status,
        public readonly ?string $errorCode,
        public readonly ?string $errorType,
        string $message = '',
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function connectionFailed(string $message): self
    {
        return new self(0, 'connection_error', 'connection_error', $message);
    }

    /**
     * Rate limits, concurrency limits, overloads, other 5xx and network errors are
     * retryable. A connection error is ambiguous (Pixelforge may have accepted the
     * request), which is safe because every create is sent with an Idempotency-Key.
     *
     * daily_limit_exceeded, content_policy_violation, validation_failed,
     * idempotency_key_reused and invalid_api_key are not: retrying won't help.
     */
    public function isRetryable(): bool
    {
        if (in_array($this->errorCode, self::RETRYABLE_CODES, true)) {
            return true;
        }

        return $this->status === 0 || $this->status >= 500;
    }
}
