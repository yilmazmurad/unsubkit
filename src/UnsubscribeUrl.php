<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Psr\Http\Message\ServerRequestInterface;
use Yilmazmurad\Unsubkit\Exception\InvalidUrlException;
use Yilmazmurad\Unsubkit\Http\TokenExtractor;

final readonly class UnsubscribeUrl implements TokenExtractor
{
    public function __construct(
        private TokenSigner $signer,
        private string $baseHttpsUrl,
        private TokenPlacement $placement = TokenPlacement::Query,
        private string $queryParameter = 'token',
    ) {
        $this->assertHttpsBase($baseHttpsUrl);
        if ($queryParameter === '' || preg_match('/^[A-Za-z0-9._-]+$/', $queryParameter) !== 1) {
            throw new InvalidUrlException('Query parameter name is invalid.');
        }
    }

    public function build(string $recipientId, string $listId, ?int $ttlSeconds = null): string
    {
        return $this->buildFromToken($this->signer->issue($recipientId, $listId, $ttlSeconds));
    }

    public function buildFromToken(string $token): string
    {
        $base = rtrim($this->baseHttpsUrl, '/');

        return match ($this->placement) {
            TokenPlacement::Query => $this->appendQuery($base, $token),
            TokenPlacement::Path => $base . '/' . rawurlencode($token),
        };
    }

    public function extract(ServerRequestInterface $request): ?string
    {
        return match ($this->placement) {
            TokenPlacement::Query => $this->extractQuery($request),
            TokenPlacement::Path => $this->extractPath($request),
        };
    }

    private function extractQuery(ServerRequestInterface $request): ?string
    {
        $params = $request->getQueryParams();
        $value = $params[$this->queryParameter] ?? null;
        if (is_string($value) && $value !== '') {
            return $value;
        }

        parse_str($request->getUri()->getQuery(), $parsed);
        $fallback = $parsed[$this->queryParameter] ?? null;

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    private function extractPath(ServerRequestInterface $request): ?string
    {
        $path = $request->getUri()->getPath();
        $basePath = parse_url($this->baseHttpsUrl, PHP_URL_PATH);
        $basePath = is_string($basePath) ? rtrim($basePath, '/') : '';

        if ($basePath !== '' && str_starts_with($path, $basePath . '/')) {
            $remainder = trim(substr($path, strlen($basePath)), '/');
            if ($remainder !== '' && !str_contains($remainder, '/')) {
                return rawurldecode($remainder);
            }
        }

        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return null;
        }

        $slash = strrpos($trimmed, '/');
        $last = $slash === false ? $trimmed : substr($trimmed, $slash + 1);

        return $last !== '' ? rawurldecode($last) : null;
    }

    private function appendQuery(string $base, string $token): string
    {
        $separator = str_contains($base, '?') ? '&' : '?';

        return $base . $separator . rawurlencode($this->queryParameter) . '=' . rawurlencode($token);
    }

    private function assertHttpsBase(string $url): void
    {
        if (str_contains($url, "\r") || str_contains($url, "\n")) {
            throw new InvalidUrlException('Unsubscribe URL must not contain CR or LF.');
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidUrlException('Unsubscribe URL must be an absolute https URL.');
        }
        if (strtolower($parts['scheme']) !== 'https') {
            throw new InvalidUrlException('Unsubscribe URL must use the https scheme.');
        }
    }
}
