<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use Yilmazmurad\Unsubkit\Clock;

final class FrozenClock implements Clock
{
    public function __construct(public int $timestamp)
    {
    }

    public function now(): int
    {
        return $this->timestamp;
    }
}
