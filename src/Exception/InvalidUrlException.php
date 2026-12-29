<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Exception;

use InvalidArgumentException;

final class InvalidUrlException extends InvalidArgumentException implements UnsubkitException
{
}
