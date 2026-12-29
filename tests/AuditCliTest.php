<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Cli\AuditCli;

final class AuditCliTest extends TestCase
{
    public function testCompliantHeadersExitZero(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'unsub');
        self::assertNotFalse($file);
        file_put_contents(
            $file,
            "List-Unsubscribe: <https://example.com/unsubscribe/opaquepart>\r\n"
            . "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n",
        );

        [$code, $stdout] = $this->runCli(['unsubkit-audit', $file]);
        unlink($file);

        self::assertSame(0, $code);
        self::assertStringContainsString('OK:', $stdout);
    }

    public function testErrorsExitNonZero(): void
    {
        $stdin = fopen('php://temp', 'r+');
        self::assertNotFalse($stdin);
        fwrite($stdin, "Subject: hello\r\n");
        rewind($stdin);

        $stdout = fopen('php://temp', 'r+');
        $stderr = fopen('php://temp', 'r+');
        self::assertNotFalse($stdout);
        self::assertNotFalse($stderr);

        $code = (new AuditCli())->run(['unsubkit-audit'], $stdin, $stdout, $stderr);
        rewind($stdout);

        self::assertSame(1, $code);
        self::assertStringContainsString('missing_list_unsubscribe', (string) stream_get_contents($stdout));
    }

    public function testHelpExitsZero(): void
    {
        [$code, $stdout] = $this->runCli(['unsubkit-audit', '--help']);
        self::assertSame(0, $code);
        self::assertStringContainsString('Usage:', $stdout);
    }

    public function testMissingFileExitsTwo(): void
    {
        $stdout = fopen('php://temp', 'r+');
        $stderr = fopen('php://temp', 'r+');
        $stdin = fopen('php://temp', 'r+');
        self::assertNotFalse($stdout);
        self::assertNotFalse($stderr);
        self::assertNotFalse($stdin);

        $code = (new AuditCli())->run(['unsubkit-audit', '/no/such/unsubkit-headers'], $stdin, $stdout, $stderr);
        self::assertSame(2, $code);
    }

    /**
     * @param list<string> $argv
     * @return array{0: int, 1: string}
     */
    private function runCli(array $argv): array
    {
        $stdin = fopen('php://temp', 'r+');
        $stdout = fopen('php://temp', 'r+');
        $stderr = fopen('php://temp', 'r+');
        self::assertNotFalse($stdin);
        self::assertNotFalse($stdout);
        self::assertNotFalse($stderr);

        $code = (new AuditCli())->run($argv, $stdin, $stdout, $stderr);
        rewind($stdout);

        return [$code, (string) stream_get_contents($stdout)];
    }
}
