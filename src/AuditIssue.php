<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

final readonly class AuditIssue
{
    public function __construct(
        public AuditSeverity $severity,
        public string $code,
        public string $message,
    ) {
    }
}
