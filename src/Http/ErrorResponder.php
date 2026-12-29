<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ResponseInterface;

interface ErrorResponder
{
    /**
     * @param array<string, string> $headers
     */
    public function respond(int $status, string $error, string $detail, array $headers = []): ResponseInterface;
}
