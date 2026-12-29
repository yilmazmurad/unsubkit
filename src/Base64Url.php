<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;

final class Base64Url
{
    public static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function decode(string $data): string
    {
        if ($data === '' || preg_match('/^[A-Za-z0-9_-]+$/', $data) !== 1) {
            throw MalformedTokenException::create('invalid base64url encoding.');
        }

        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw MalformedTokenException::create('invalid base64url encoding.');
        }

        return $decoded;
    }
}
