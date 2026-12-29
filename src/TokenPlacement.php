<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

enum TokenPlacement: string
{
    case Query = 'query';
    case Path = 'path';
}
