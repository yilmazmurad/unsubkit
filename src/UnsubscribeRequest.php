<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Psr\Http\Message\ServerRequestInterface;

final readonly class UnsubscribeRequest
{
    public function __construct(
        public TokenPayload $payload,
        public string $token,
        public ServerRequestInterface $httpRequest,
    ) {
    }
}
