<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

final readonly class SystemClock implements Clock
{
    public function now(): int
    {
        return time();
    }
}
