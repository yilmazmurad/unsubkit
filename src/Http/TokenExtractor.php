<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ServerRequestInterface;

interface TokenExtractor
{
    public function extract(ServerRequestInterface $request): ?string;
}
