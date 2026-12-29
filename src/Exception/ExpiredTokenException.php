<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

final class ExpiredTokenException extends TokenException
{
    public function __construct(public readonly int $expiresAt)
    {
        parent::__construct(sprintf('Unsubscribe token expired at %d.', $expiresAt));
    }
}
