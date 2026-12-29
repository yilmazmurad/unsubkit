<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Cli;

use Yilmazmurad\Unsubkit\Auditor;

final class AuditCli
{
    /**
     * @param list<string> $argv
     * @param resource $stdin
     * @param resource $stdout
     * @param resource $stderr
     */
    public function run(array $argv, $stdin, $stdout, $stderr): int
    {
        $path = $argv[1] ?? null;
        if ($path === '-h' || $path === '--help') {
            fwrite($stdout, "Usage: unsubkit-audit [file]\nReads RFC 5322 headers from a file or stdin and audits List-Unsubscribe.\n");

            return 0;
        }

        if ($path === null || $path === '-') {
            $raw = stream_get_contents($stdin);
        } else {
            if (!is_readable($path)) {
                fwrite($stderr, sprintf("Cannot read file: %s\n", $path));

                return 2;
            }
            $raw = file_get_contents($path);
        }

        if ($raw === false || $raw === '') {
            fwrite($stderr, "No header content to audit.\n");

            return 2;
        }

        $report = (new Auditor())->audit($raw);
        fwrite($stdout, $report->format());

        return $report->hasErrors() ? 1 : 0;
    }
}
