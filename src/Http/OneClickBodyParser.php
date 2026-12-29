<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ServerRequestInterface;

final class OneClickBodyParser
{
    public const FIELD = 'List-Unsubscribe';
    public const VALUE = 'One-Click';

    public function isOneClick(ServerRequestInterface $request): bool
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed) && $this->fieldMatches($parsed[self::FIELD] ?? null)) {
            return true;
        }

        $contentType = $request->getHeaderLine('Content-Type');
        $contentTypeLower = strtolower($contentType);
        $raw = $this->readBody($request);

        if ($raw === '') {
            return false;
        }

        if (str_contains($contentTypeLower, 'multipart/form-data')) {
            return $this->multipartHasOneClick($contentType, $raw);
        }

        if ($contentTypeLower === '' || str_contains($contentTypeLower, 'application/x-www-form-urlencoded')) {
            parse_str($raw, $fields);

            return $this->fieldMatches($fields[self::FIELD] ?? null);
        }

        return false;
    }

    private function fieldMatches(mixed $value): bool
    {
        return is_string($value) && $value === self::VALUE;
    }

    private function readBody(ServerRequestInterface $request): string
    {
        $body = $request->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }

        $contents = $body->getContents();
        if ($body->isSeekable()) {
            $body->rewind();
        }

        return $contents;
    }

    private function multipartHasOneClick(string $contentType, string $raw): bool
    {
        if (preg_match('/boundary=(?:"([^"]+)"|([^;]+))/i', $contentType, $matches) !== 1) {
            return false;
        }

        $boundary = trim($matches[1] !== '' ? $matches[1] : $matches[2]);
        if ($boundary === '') {
            return false;
        }

        $parts = explode('--' . $boundary, $raw);
        foreach ($parts as $part) {
            $part = ltrim($part, "\r\n");
            if ($part === '' || str_starts_with($part, '--')) {
                continue;
            }

            $sections = preg_split("/\r\n\r\n|\n\n/", $part, 2);
            if ($sections === false || count($sections) !== 2) {
                continue;
            }

            [$headers, $value] = $sections;
            if (preg_match('/content-disposition:\s*form-data;[^\n]*\bname="?' . preg_quote(self::FIELD, '/') . '"?/i', $headers) !== 1) {
                continue;
            }

            $value = rtrim($value, "\r\n");
            if ($value === self::VALUE) {
                return true;
            }
        }

        return false;
    }
}
