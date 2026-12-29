<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

enum AuditSeverity: string
{
    case Error = 'error';
    case Warning = 'warning';
}
