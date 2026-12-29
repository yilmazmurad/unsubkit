<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Auditor;
use Yilmazmurad\Unsubkit\AuditSeverity;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

final class AuditorTest extends TestCase
{
    public function testRfc8058SimpleExampleIsCompliant(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '<https://example.com/unsubscribe/opaquepart>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertTrue($report->isCompliant());
        self::assertSame(['https://example.com/unsubscribe/opaquepart'], $report->uris);
        self::assertSame([], $report->issues);
    }

    public function testRfc8058ComplexFoldedHeaders(): void
    {
        $raw = "List-Unsubscribe:\r\n"
            . "    <mailto:listrequest@example.com?subject=unsubscribe>,\r\n"
            . "    <https://example.com/unsubscribe.html?opaque=123456789>\r\n"
            . "List-Unsubscribe-Post: List-Unsubscribe=One-Click\r\n"
            . "\r\n"
            . "Subject: hello\r\n";

        $report = (new Auditor())->audit($raw);

        self::assertTrue($report->isCompliant());
        self::assertContains('https://example.com/unsubscribe.html?opaque=123456789', $report->uris);
        self::assertContains('mailto:listrequest@example.com?subject=unsubscribe', $report->uris);
    }

    public function testRfc2369CommentAndMailto(): void
    {
        $report = (new Auditor())->audit(
            "List-Unsubscribe: (Use this command to get off the list)\r\n"
            . " <mailto:list-manager@host.com?body=unsubscribe%20list>\r\n",
        );

        self::assertTrue($report->hasErrors());
        self::assertSame(['mailto:list-manager@host.com?body=unsubscribe%20list'], $report->uris);
        self::assertContains('mailto_only', array_map(static fn ($issue) => $issue->code, $report->warnings()));
        self::assertContains('missing_https_uri', array_map(static fn ($issue) => $issue->code, $report->errors()));
    }

    public function testRfc2369HttpAndMailtoExample(): void
    {
        $raw = "List-Unsubscribe: <http://www.host.com/list.cgi?cmd=unsub&lst=list>,\r\n"
            . " <mailto:list-request@host.com?subject=unsubscribe>\r\n";

        $report = (new Auditor())->audit($raw);
        $codes = array_map(static fn ($issue) => $issue->code, $report->issues);

        self::assertContains('http_uri', $codes);
        self::assertContains('missing_https_uri', $codes);
        self::assertContains('missing_post_header', $codes);
    }

    public function testGeneratedHeadersPassAudit(): void
    {
        $headers = ListUnsubscribe::create()
            ->withHttps('https://example.com/u/abc')
            ->withMailto('leave@example.com', 'unsubscribe')
            ->oneClick()
            ->headers();

        $report = (new Auditor())->audit($headers);
        self::assertTrue($report->isCompliant());
    }

    public function testMissingHeader(): void
    {
        $report = (new Auditor())->audit(['Subject' => 'Hello']);
        self::assertSame('missing_list_unsubscribe', $report->errors()[0]->code);
    }

    public function testWrongPostHeaderValue(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '<https://example.com/u>',
            'List-Unsubscribe-Post' => 'One-Click',
        ]);

        self::assertContains('invalid_post_header', array_map(static fn ($issue) => $issue->code, $report->errors()));
    }

    public function testWhitespaceInsideAngleBracketsIsWarnedAndStripped(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '< https://example.com/u >',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertContains('whitespace_in_uri', array_map(static fn ($issue) => $issue->code, $report->warnings()));
        self::assertSame(['https://example.com/u'], $report->uris);
    }

    public function testTooManyUrisWarns(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '<https://example.com/a>, <https://example.com/b>, <mailto:x@example.com>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertTrue($report->isCompliant());
        self::assertContains('too_many_uris', array_map(static fn ($issue) => $issue->code, $report->warnings()));
    }

    public function testHeaderInjectionIsAnError(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => "<https://example.com/u>\r\nBcc: evil@example.com",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertContains('header_injection', array_map(static fn ($issue) => $issue->code, $report->errors()));
    }

    public function testCommentsInsideAngleBracketsAreIgnored(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '<https://example.com/u(comment)>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertSame(['https://example.com/u'], $report->uris);
        self::assertTrue($report->isCompliant());
    }

    public function testCaseInsensitiveHeaderNames(): void
    {
        $report = (new Auditor())->audit([
            'list-unsubscribe' => '<https://example.com/u>',
            'LIST-UNSUBSCRIBE-POST' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertTrue($report->isCompliant());
    }

    public function testFormatIncludesSeverity(): void
    {
        $report = (new Auditor())->audit([]);
        self::assertStringContainsString('[ERROR] missing_list_unsubscribe', $report->format());
        self::assertSame(AuditSeverity::Error, $report->errors()[0]->severity);
    }

    public function testRelativeUriIsAnError(): void
    {
        $report = (new Auditor())->audit([
            'List-Unsubscribe' => '</unsubscribe>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);

        self::assertContains('relative_uri', array_map(static fn ($issue) => $issue->code, $report->errors()));
    }
}
