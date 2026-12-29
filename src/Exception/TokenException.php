<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

use RuntimeException;

abstract class TokenException extends RuntimeException implements UnsubkitException
{
}
