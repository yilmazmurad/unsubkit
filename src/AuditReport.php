<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

final readonly class AuditReport
{
    /**
     * @param list<AuditIssue> $issues
     * @param list<string> $uris
     */
    public function __construct(
        public array $issues,
        public array $uris,
        public ?string $listUnsubscribe,
        public ?string $listUnsubscribePost,
    ) {
    }

    public function isCompliant(): bool
    {
        return !$this->hasErrors();
    }

    public function hasErrors(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === AuditSeverity::Error) {
                return true;
            }
        }

        return false;
    }

    public function hasWarnings(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === AuditSeverity::Warning) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<AuditIssue>
     */
    public function errors(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn (AuditIssue $issue): bool => $issue->severity === AuditSeverity::Error,
        ));
    }

    /**
     * @return list<AuditIssue>
     */
    public function warnings(): array
    {
        return array_values(array_filter(
            $this->issues,
            static fn (AuditIssue $issue): bool => $issue->severity === AuditSeverity::Warning,
        ));
    }

    public function format(): string
    {
        if ($this->issues === []) {
            return "OK: List-Unsubscribe headers satisfy RFC 8058 one-click requirements.\n";
        }

        $lines = [];
        foreach ($this->issues as $issue) {
            $lines[] = sprintf('[%s] %s: %s', strtoupper($issue->severity->value), $issue->code, $issue->message);
        }

        return implode("\n", $lines) . "\n";
    }
}
