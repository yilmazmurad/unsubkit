<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Base64Url;
use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\SystemClock;

final class SupportClassesTest extends TestCase
{
    public function testBase64UrlRoundTrip(): void
    {
        $encoded = Base64Url::encode("hello\xffworld");
        self::assertSame("hello\xffworld", Base64Url::decode($encoded));
        self::assertDoesNotMatchRegularExpression('/[+\/=]/', $encoded);
    }

    public function testBase64UrlRejectsInvalidInput(): void
    {
        $this->expectException(MalformedTokenException::class);
        Base64Url::decode('@@@');
    }

    public function testKeyRingFindAndIds(): void
    {
        $current = new SigningKey('cur', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa');
        $previous = new SigningKey('old', 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb');
        $ring = new KeyRing($current, [$previous]);

        self::assertSame($current, $ring->find('cur'));
        self::assertSame($previous, $ring->find('old'));
        self::assertNull($ring->find('missing'));
        self::assertSame(['cur', 'old'], $ring->ids());
    }

    public function testSystemClockReturnsUnixTime(): void
    {
        $now = (new SystemClock())->now();
        self::assertEqualsWithDelta(time(), $now, 2);
    }
}
