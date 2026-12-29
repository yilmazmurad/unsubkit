<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

final class UnknownKeyIdException extends TokenException
{
    public function __construct(public readonly string $keyId)
    {
        parent::__construct(sprintf('Unknown unsubscribe token key id "%s".', $keyId));
    }
}
