<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\Unsubkit\Exception\ExpiredTokenException;
use Yilmazmurad\Unsubkit\Exception\InvalidKeyException;
use Yilmazmurad\Unsubkit\Exception\InvalidSignatureException;
use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;
use Yilmazmurad\Unsubkit\Exception\UnknownKeyIdException;
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\TokenFailure;
use Yilmazmurad\Unsubkit\TokenPayload;
use Yilmazmurad\Unsubkit\TokenSigner;

final class TokenSignerTest extends TestCase
{
    private const KEY_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const KEY_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testRoundTripWithoutExpiry(): void
    {
        $signer = $this->signer('k1', self::KEY_A, 1_700_000_000);
        $token = $signer->issue('user-42', 'newsletter');
        $payload = $signer->verify($token);

        self::assertSame('user-42', $payload->recipientId);
        self::assertSame('newsletter', $payload->listId);
        self::assertSame(1_700_000_000, $payload->issuedAt);
        self::assertNull($payload->expiresAt);
        self::assertSame(3, substr_count($token, '.') + 1);
        self::assertDoesNotMatchRegularExpression('/[+\/=]/', $token);
    }

    public function testRoundTripWithExpiry(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $signer = new TokenSigner(new KeyRing(new SigningKey('k1', self::KEY_A)), $clock);
        $token = $signer->issue('user-42', 'newsletter', 3600);
        $payload = $signer->verify($token);

        self::assertSame(1_700_003_600, $payload->expiresAt);
    }

    public function testTamperedPayloadIsRejected(): void
    {
        $signer = $this->signer('k1', self::KEY_A, 1_700_000_000);
        $token = $signer->issue('user-42', 'newsletter');
        $parts = explode('.', $token);
        $parts[1] = rtrim(strtr(base64_encode('{"rid":"other","lid":"newsletter","iat":1700000000}'), '+/', '-_'), '=');
        $tampered = implode('.', $parts);

        $this->expectException(InvalidSignatureException::class);
        $signer->verify($tampered);
    }

    public function testTamperedSignatureIsRejected(): void
    {
        $signer = $this->signer('k1', self::KEY_A, 1_700_000_000);
        $token = $signer->issue('user-42', 'newsletter');
        $tampered = substr($token, 0, -2) . 'aa';

        $result = $signer->tryVerify($tampered);
        self::assertFalse($result->valid);
        self::assertSame(TokenFailure::BadSignature, $result->failure);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $signer = new TokenSigner(new KeyRing(new SigningKey('k1', self::KEY_A)), $clock);
        $token = $signer->issue('user-42', 'newsletter', 10);
        $clock->timestamp = 1_700_000_010;

        $this->expectException(ExpiredTokenException::class);
        $signer->verify($token);
    }

    public function testKeyRotationVerifiesPreviousKey(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $oldKey = new SigningKey('old', self::KEY_A);
        $newKey = new SigningKey('new', self::KEY_B);

        $oldSigner = new TokenSigner(new KeyRing($oldKey), $clock);
        $token = $oldSigner->issue('user-42', 'newsletter');

        $rotated = new TokenSigner(new KeyRing($newKey, [$oldKey]), $clock);
        $payload = $rotated->verify($token);
        self::assertSame('user-42', $payload->recipientId);

        $fresh = $rotated->issue('user-99', 'newsletter');
        self::assertSame('user-99', $rotated->verify($fresh)->recipientId);
        self::assertStringContainsString('.', $fresh);
    }

    public function testUnknownKidIsRejected(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $issuer = new TokenSigner(new KeyRing(new SigningKey('old', self::KEY_A)), $clock);
        $token = $issuer->issue('user-42', 'newsletter');

        $verifier = new TokenSigner(new KeyRing(new SigningKey('new', self::KEY_B)), $clock);
        $result = $verifier->tryVerify($token);

        self::assertFalse($result->valid);
        self::assertSame(TokenFailure::UnknownKeyId, $result->failure);
        self::assertInstanceOf(UnknownKeyIdException::class, $result->exception);
    }

    public function testMalformedTokens(): void
    {
        $signer = $this->signer('k1', self::KEY_A, 1_700_000_000);

        foreach (['', 'abc', 'a.b', 'a.b.c.d', "a.b.c\n", '!!!.???.###'] as $token) {
            $result = $signer->tryVerify($token);
            self::assertFalse($result->valid, $token);
            self::assertSame(TokenFailure::Malformed, $result->failure, $token);
        }
    }

    public function testShortKeyIsRejected(): void
    {
        $this->expectException(InvalidKeyException::class);
        new SigningKey('k1', 'too-short');
    }

    public function testEmptyKeyIdIsRejected(): void
    {
        $this->expectException(InvalidKeyException::class);
        new SigningKey('', self::KEY_A);
    }

    public function testDuplicateKeyIdIsRejected(): void
    {
        $this->expectException(InvalidKeyException::class);
        new KeyRing(new SigningKey('k1', self::KEY_A), [new SigningKey('k1', self::KEY_B)]);
    }

    public function testEmptyRecipientIsRejected(): void
    {
        $this->expectException(MalformedTokenException::class);
        new TokenPayload('', 'list', 1);
    }

    public function testExpiryBeforeIssuedAtIsRejected(): void
    {
        $this->expectException(MalformedTokenException::class);
        new TokenPayload('user', 'list', 100, 50);
    }

    public function testFutureIssuedAtIsRejected(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $signer = new TokenSigner(new KeyRing(new SigningKey('k1', self::KEY_A)), $clock);
        $token = $signer->sign(new TokenPayload('user', 'list', 1_700_000_120));

        $this->expectException(MalformedTokenException::class);
        $signer->verify($token);
    }

    public function testSignUsesCurrentKeyId(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        $signer = new TokenSigner(
            new KeyRing(new SigningKey('current', self::KEY_B), [new SigningKey('old', self::KEY_A)]),
            $clock,
        );
        $token = $signer->issue('user', 'list');
        $headerJson = base64_decode(strtr(explode('.', $token)[0], '-_', '+/'), true);
        self::assertNotFalse($headerJson);
        self::assertStringContainsString('"kid":"current"', $headerJson);
    }

    private function signer(string $kid, string $secret, int $now): TokenSigner
    {
        return new TokenSigner(new KeyRing(new SigningKey($kid, $secret)), new FrozenClock($now));
    }
}
