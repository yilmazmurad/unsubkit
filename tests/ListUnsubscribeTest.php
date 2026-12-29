<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Exception\InvalidHeaderException;
use Yilmazmurad\Unsubkit\Exception\OneClickRequiresHttpsException;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

final class ListUnsubscribeTest extends TestCase
{
    public function testRfc8058SimpleExample(): void
    {
        $headers = ListUnsubscribe::create()
            ->withHttps('https://example.com/unsubscribe/opaquepart')
            ->oneClick()
            ->headers();

        self::assertSame('<https://example.com/unsubscribe/opaquepart>', $headers['List-Unsubscribe']);
        self::assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
    }

    public function testRfc8058ComplexExamplePutsHttpsFirst(): void
    {
        $headers = ListUnsubscribe::create()
            ->withMailto('listrequest@example.com', 'unsubscribe')
            ->withHttps('https://example.com/unsubscribe.html?opaque=123456789')
            ->oneClick()
            ->headers();

        self::assertSame(
            '<https://example.com/unsubscribe.html?opaque=123456789>, <mailto:listrequest@example.com?subject=unsubscribe>',
            $headers['List-Unsubscribe'],
        );
        self::assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
    }

    public function testRfc2369MailtoExampleWithoutOneClick(): void
    {
        $headers = ListUnsubscribe::create()
            ->withMailto('list@host.com', 'unsubscribe')
            ->headers();

        self::assertSame('<mailto:list@host.com?subject=unsubscribe>', $headers['List-Unsubscribe']);
        self::assertArrayNotHasKey('List-Unsubscribe-Post', $headers);
    }

    public function testRfc2369HttpAndMailtoExample(): void
    {
        $headers = ListUnsubscribe::create()
            ->withHttp('http://www.host.com/list.cgi?cmd=unsub&lst=list')
            ->withMailto('list-request@host.com', 'unsubscribe')
            ->headers();

        self::assertSame(
            '<http://www.host.com/list.cgi?cmd=unsub&lst=list>, <mailto:list-request@host.com?subject=unsubscribe>',
            $headers['List-Unsubscribe'],
        );
    }

    public function testMailtoSubjectIsPercentEncoded(): void
    {
        $headers = ListUnsubscribe::create()
            ->withMailto('list-manager@host.com', 'unsubscribe list')
            ->headers();

        self::assertSame('<mailto:list-manager@host.com?subject=unsubscribe%20list>', $headers['List-Unsubscribe']);
    }

    public function testMailtoPrefixIsAccepted(): void
    {
        $headers = ListUnsubscribe::create()
            ->withMailto('mailto:list-off@host.com')
            ->headers();

        self::assertSame('<mailto:list-off@host.com>', $headers['List-Unsubscribe']);
    }

    public function testOneClickWithoutHttpsThrows(): void
    {
        $this->expectException(OneClickRequiresHttpsException::class);

        ListUnsubscribe::create()
            ->withMailto('list@host.com', 'unsubscribe')
            ->oneClick();
    }

    public function testOneClickRejectsHttpUri(): void
    {
        $builder = ListUnsubscribe::create()
            ->withHttps('https://example.com/unsub')
            ->oneClick();

        $this->expectException(OneClickRequiresHttpsException::class);
        $builder->withHttp('http://example.com/unsub');
    }

    public function testEnablingOneClickAfterHttpThrows(): void
    {
        $this->expectException(OneClickRequiresHttpsException::class);

        ListUnsubscribe::create()
            ->withHttp('http://example.com/unsub')
            ->oneClick();
    }

    public function testWithHttpsRejectsHttpScheme(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withHttps('http://example.com/unsub');
    }

    public function testRelativeUriIsRejected(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withHttps('/unsubscribe');
    }

    #[DataProvider('injectionProvider')]
    public function testCrLfInjectionIsRejected(string $url): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withHttps($url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function injectionProvider(): iterable
    {
        yield 'cr' => ["https://example.com/unsub\rX-Injected: 1"];
        yield 'lf' => ["https://example.com/unsub\nX-Injected: 1"];
        yield 'crlf' => ["https://example.com/unsub\r\nBcc: evil@example.com"];
    }

    public function testMailtoInjectionIsRejected(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withMailto("list@host.com\nBcc: evil@example.com");
    }

    public function testEmptyHeadersThrow(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->headers();
    }

    public function testFoldKeepsShortHeadersOnOneLine(): void
    {
        $lines = ListUnsubscribe::create()
            ->withHttps('https://example.com/u')
            ->oneClick()
            ->fold();

        self::assertSame(
            [
                'List-Unsubscribe: <https://example.com/u>',
                'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
            ],
            $lines,
        );
    }

    public function testFoldWrapsLongUriListsAt78Characters(): void
    {
        $lines = ListUnsubscribe::create()
            ->withHttps('https://example.com/unsubscribe.html?opaque=123456789')
            ->withMailto('listrequest@example.com', 'unsubscribe')
            ->oneClick()
            ->fold(78);

        self::assertNotEmpty($lines);
        foreach ($lines as $line) {
            if (!str_starts_with($line, ' ')) {
                self::assertLessThanOrEqual(78, strlen($line));
            }
        }

        self::assertStringStartsWith('List-Unsubscribe:', $lines[0]);
        $joined = implode('', array_map(static fn (string $line): string => ltrim($line), $lines));
        self::assertStringContainsString('<https://example.com/unsubscribe.html?opaque=123456789>', $joined);
        self::assertStringContainsString('<mailto:listrequest@example.com?subject=unsubscribe>', $joined);
    }

    public function testBuilderIsImmutable(): void
    {
        $base = ListUnsubscribe::create();
        $withHttps = $base->withHttps('https://example.com/u');

        $this->expectException(InvalidHeaderException::class);
        $base->headers();
        unset($withHttps);
    }

    public function testWhitespaceInUriIsRejected(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withHttps('https://example.com/un sub');
    }

    public function testInvalidMailtoIsRejected(): void
    {
        $this->expectException(InvalidHeaderException::class);
        ListUnsubscribe::create()->withMailto('not-an-email');
    }

    public function testOneClickCanBeDisabled(): void
    {
        $headers = ListUnsubscribe::create()
            ->withHttps('https://example.com/u')
            ->oneClick()
            ->oneClick(false)
            ->headers();

        self::assertArrayNotHasKey('List-Unsubscribe-Post', $headers);
    }

    public function testWithHttpPromotesHttps(): void
    {
        $headers = ListUnsubscribe::create()
            ->withHttp('https://example.com/u')
            ->headers();

        self::assertSame('<https://example.com/u>', $headers['List-Unsubscribe']);
    }
}
