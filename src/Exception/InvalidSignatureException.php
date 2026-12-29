<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

final class InvalidSignatureException extends TokenException
{
    public function __construct()
    {
        parent::__construct('Unsubscribe token signature is invalid.');
    }
}
