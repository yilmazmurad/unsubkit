<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

use InvalidArgumentException;

final class InvalidKeyException extends InvalidArgumentException implements UnsubkitException
{
    public static function tooShort(int $length): self
    {
        return new self(sprintf('HMAC keys must be at least 32 bytes; got %d.', $length));
    }

    public static function emptyId(): self
    {
        return new self('Key id must be a non-empty string.');
    }

    public static function duplicateId(string $id): self
    {
        return new self(sprintf('Duplicate key id "%s" in key ring.', $id));
    }
}
