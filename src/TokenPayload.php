<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;

final readonly class TokenPayload
{
    public function __construct(
        public string $recipientId,
        public string $listId,
        public int $issuedAt,
        public ?int $expiresAt = null,
    ) {
        if ($recipientId === '') {
            throw MalformedTokenException::create('recipient id must not be empty.');
        }
        if ($listId === '') {
            throw MalformedTokenException::create('list id must not be empty.');
        }
        if ($expiresAt !== null && $expiresAt < $issuedAt) {
            throw MalformedTokenException::create('expiry must not precede issued-at.');
        }
    }

    /**
     * @return array{rid: string, lid: string, iat: int, exp?: int}
     */
    public function toArray(): array
    {
        $data = [
            'rid' => $this->recipientId,
            'lid' => $this->listId,
            'iat' => $this->issuedAt,
        ];
        if ($this->expiresAt !== null) {
            $data['exp'] = $this->expiresAt;
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $rid = $data['rid'] ?? null;
        $lid = $data['lid'] ?? null;
        $iat = $data['iat'] ?? null;
        $exp = $data['exp'] ?? null;

        if (!is_string($rid) || !is_string($lid) || !is_int($iat)) {
            throw MalformedTokenException::create('payload is missing required fields.');
        }
        if ($exp !== null && !is_int($exp)) {
            throw MalformedTokenException::create('expiry must be an integer unix timestamp.');
        }

        return new self($rid, $lid, $iat, $exp);
    }
}
