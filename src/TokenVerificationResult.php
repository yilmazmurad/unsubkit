<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\TokenException;

final readonly class TokenVerificationResult
{
    private function __construct(
        public bool $valid,
        public ?TokenPayload $payload,
        public ?TokenFailure $failure,
        public ?TokenException $exception,
    ) {
    }

    public static function ok(TokenPayload $payload): self
    {
        return new self(true, $payload, null, null);
    }

    public static function fail(TokenFailure $failure, TokenException $exception): self
    {
        return new self(false, null, $failure, $exception);
    }
}
