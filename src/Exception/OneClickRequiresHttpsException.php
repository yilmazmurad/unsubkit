<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

final class OneClickRequiresHttpsException extends InvalidHeaderException
{
    public static function missingHttpsUri(): self
    {
        return new self('One-click unsubscribe requires at least one https URI in List-Unsubscribe.');
    }

    public static function httpUriNotAllowed(string $uri): self
    {
        return new self(sprintf('One-click unsubscribe does not allow non-https HTTP URIs: %s', $uri));
    }
}
