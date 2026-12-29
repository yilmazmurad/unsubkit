<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use JsonException;
use Yilmazmurad\Unsubkit\Exception\ExpiredTokenException;
use Yilmazmurad\Unsubkit\Exception\InvalidSignatureException;
use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;
use Yilmazmurad\Unsubkit\Exception\TokenException;
use Yilmazmurad\Unsubkit\Exception\UnknownKeyIdException;

final readonly class TokenSigner
{
    private const TYPE = 'unsubkit';
    private const ALG = 'HS256';
    private const MAX_FUTURE_SKEW = 60;

    public function __construct(
        private KeyRing $keyRing,
        private Clock $clock = new SystemClock(),
    ) {
    }

    public function issue(string $recipientId, string $listId, ?int $ttlSeconds = null): string
    {
        $now = $this->clock->now();
        $expiresAt = $ttlSeconds === null ? null : $now + $ttlSeconds;

        return $this->sign(new TokenPayload($recipientId, $listId, $now, $expiresAt));
    }

    public function sign(TokenPayload $payload): string
    {
        $key = $this->keyRing->current;
        $header = [
            'typ' => self::TYPE,
            'alg' => self::ALG,
            'kid' => $key->id,
        ];

        try {
            $headerPart = Base64Url::encode(json_encode($header, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $payloadPart = Base64Url::encode(json_encode($payload->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        } catch (JsonException $e) {
            throw MalformedTokenException::create('unable to encode token payload.');
        }

        $signingInput = $headerPart . '.' . $payloadPart;
        $signature = Base64Url::encode(hash_hmac('sha256', $signingInput, $key->secret, true));

        return $signingInput . '.' . $signature;
    }

    public function verify(string $token): TokenPayload
    {
        $result = $this->tryVerify($token);
        if ($result->valid && $result->payload !== null) {
            return $result->payload;
        }

        throw $result->exception ?? MalformedTokenException::create('verification failed.');
    }

    public function tryVerify(string $token): TokenVerificationResult
    {
        try {
            return TokenVerificationResult::ok($this->doVerify($token));
        } catch (MalformedTokenException $e) {
            return TokenVerificationResult::fail(TokenFailure::Malformed, $e);
        } catch (InvalidSignatureException $e) {
            return TokenVerificationResult::fail(TokenFailure::BadSignature, $e);
        } catch (UnknownKeyIdException $e) {
            return TokenVerificationResult::fail(TokenFailure::UnknownKeyId, $e);
        } catch (ExpiredTokenException $e) {
            return TokenVerificationResult::fail(TokenFailure::Expired, $e);
        } catch (TokenException $e) {
            return TokenVerificationResult::fail(TokenFailure::Malformed, $e);
        }
    }

    private function doVerify(string $token): TokenPayload
    {
        if ($token === '' || str_contains($token, "\r") || str_contains($token, "\n")) {
            throw MalformedTokenException::create('token is empty or contains line breaks.');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw MalformedTokenException::create('token must contain three base64url segments.');
        }

        [$headerPart, $payloadPart, $signaturePart] = $parts;
        $headerJson = Base64Url::decode($headerPart);
        $payloadJson = Base64Url::decode($payloadPart);
        $signature = Base64Url::decode($signaturePart);

        try {
            $header = json_decode($headerJson, true, 8, JSON_THROW_ON_ERROR);
            $payloadData = json_decode($payloadJson, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MalformedTokenException::create('token JSON is invalid.');
        }

        if (!is_array($header) || !is_array($payloadData)) {
            throw MalformedTokenException::create('token JSON must be an object.');
        }

        $alg = $header['alg'] ?? null;
        $typ = $header['typ'] ?? null;
        $kid = $header['kid'] ?? null;
        if ($alg !== self::ALG || $typ !== self::TYPE || !is_string($kid) || $kid === '') {
            throw MalformedTokenException::create('token header is invalid.');
        }

        $key = $this->keyRing->find($kid);
        if ($key === null) {
            throw new UnknownKeyIdException($kid);
        }

        $expected = hash_hmac('sha256', $headerPart . '.' . $payloadPart, $key->secret, true);
        if (!hash_equals($expected, $signature)) {
            throw new InvalidSignatureException();
        }

        $payload = TokenPayload::fromArray($payloadData);
        $now = $this->clock->now();
        if ($payload->issuedAt > $now + self::MAX_FUTURE_SKEW) {
            throw MalformedTokenException::create('issued-at is too far in the future.');
        }
        if ($payload->expiresAt !== null && $payload->expiresAt <= $now) {
            throw new ExpiredTokenException($payload->expiresAt);
        }

        return $payload;
    }
}
