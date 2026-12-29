<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\InvalidKeyException;

final readonly class SigningKey
{
    public const MIN_BYTES = 32;

    public function __construct(
        public string $id,
        public string $secret,
    ) {
        if ($id === '' || preg_match('/^[A-Za-z0-9._-]+$/', $id) !== 1) {
            throw InvalidKeyException::emptyId();
        }

        $length = strlen($secret);
        if ($length < self::MIN_BYTES) {
            throw InvalidKeyException::tooShort($length);
        }
    }
}
