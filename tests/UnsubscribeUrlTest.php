<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Exception\InvalidUrlException;
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\TokenPlacement;
use Yilmazmurad\Unsubkit\TokenSigner;
use Yilmazmurad\Unsubkit\UnsubscribeUrl;

final class UnsubscribeUrlTest extends TestCase
{
    public function testQueryPlacementBuildsAndExtractsToken(): void
    {
        $url = $this->url(TokenPlacement::Query);
        $built = $url->build('user-1', 'news');

        self::assertStringStartsWith('https://example.com/unsubscribe?token=', $built);

        $request = new ServerRequest('POST', $built);
        $token = $url->extract($request);
        self::assertNotNull($token);
        self::assertSame($built, $url->buildFromToken($token));
    }

    public function testPathPlacementBuildsAndExtractsToken(): void
    {
        $url = $this->url(TokenPlacement::Path);
        $built = $url->build('user-1', 'news');

        self::assertStringStartsWith('https://example.com/unsubscribe/', $built);
        self::assertStringNotContainsString('?token=', $built);

        $request = new ServerRequest('GET', $built);
        $token = $url->extract($request);
        self::assertNotNull($token);
        self::assertSame($built, $url->buildFromToken($token));
    }

    public function testCustomQueryParameter(): void
    {
        $signer = $this->signer();
        $url = new UnsubscribeUrl($signer, 'https://example.com/u', TokenPlacement::Query, 'u');
        $built = $url->build('user-1', 'news');

        self::assertStringContainsString('?u=', $built);
        $request = new ServerRequest('POST', $built);
        self::assertNotNull($url->extract($request));
    }

    public function testHttpBaseUrlIsRejected(): void
    {
        $this->expectException(InvalidUrlException::class);
        new UnsubscribeUrl($this->signer(), 'http://example.com/unsubscribe');
    }

    public function testMissingTokenReturnsNull(): void
    {
        $url = $this->url(TokenPlacement::Query);
        $request = new ServerRequest('POST', 'https://example.com/unsubscribe');

        self::assertNull($url->extract($request));
    }

    private function url(TokenPlacement $placement): UnsubscribeUrl
    {
        return new UnsubscribeUrl($this->signer(), 'https://example.com/unsubscribe', $placement);
    }

    private function signer(): TokenSigner
    {
        return new TokenSigner(
            new KeyRing(new SigningKey('k1', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')),
            new FrozenClock(1_700_000_000),
        );
    }
}
