<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

final class MalformedTokenException extends TokenException
{
    public static function create(string $reason): self
    {
        return new self('Malformed unsubscribe token: ' . $reason);
    }
}
