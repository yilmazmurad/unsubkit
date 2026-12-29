<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yilmazmurad\Unsubkit\TokenPayload;

interface ConfirmationRenderer
{
    public function render(ServerRequestInterface $request, ?TokenPayload $payload): ResponseInterface;
}
