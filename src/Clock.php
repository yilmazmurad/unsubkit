<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

interface Clock
{
    public function now(): int;
}
