<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

use Yilmazmurad\Unsubkit\Exception\InvalidHeaderException;
use Yilmazmurad\Unsubkit\Exception\OneClickRequiresHttpsException;

/**
 * Builds RFC 2369 List-Unsubscribe and RFC 8058 List-Unsubscribe-Post headers.
 */
final readonly class ListUnsubscribe
{
    public const POST_HEADER_VALUE = 'List-Unsubscribe=One-Click';

    /**
     * @param list<string> $httpsUris
     * @param list<string> $httpUris
     * @param list<string> $mailtoUris
     */
    private function __construct(
        private array $httpsUris,
        private array $httpUris,
        private array $mailtoUris,
        private bool $oneClick,
    ) {
    }

    public static function create(): self
    {
        return new self([], [], [], false);
    }

    public function withHttps(string $url): self
    {
        $normalized = $this->normalizeHttpUri($url, requireHttps: true);

        return new self(
            [...$this->httpsUris, $normalized],
            $this->httpUris,
            $this->mailtoUris,
            $this->oneClick,
        );
    }

    /**
     * RFC 2369 allows http URIs, but one-click (RFC 8058) does not.
     */
    public function withHttp(string $url): self
    {
        $normalized = $this->normalizeHttpUri($url, requireHttps: false);
        if (str_starts_with(strtolower($normalized), 'https://')) {
            return $this->withHttps($normalized);
        }

        if ($this->oneClick) {
            throw OneClickRequiresHttpsException::httpUriNotAllowed($normalized);
        }

        return new self(
            $this->httpsUris,
            [...$this->httpUris, $normalized],
            $this->mailtoUris,
            $this->oneClick,
        );
    }

    public function withMailto(string $address, ?string $subject = null): self
    {
        $uri = $this->buildMailtoUri($address, $subject);

        return new self(
            $this->httpsUris,
            $this->httpUris,
            [...$this->mailtoUris, $uri],
            $this->oneClick,
        );
    }

    public function oneClick(bool $enabled = true): self
    {
        if ($enabled) {
            if ($this->httpUris !== []) {
                throw OneClickRequiresHttpsException::httpUriNotAllowed($this->httpUris[0]);
            }
            if ($this->httpsUris === []) {
                throw OneClickRequiresHttpsException::missingHttpsUri();
            }
        }

        return new self(
            $this->httpsUris,
            $this->httpUris,
            $this->mailtoUris,
            $enabled,
        );
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        $uris = $this->uris();
        if ($uris === []) {
            throw new InvalidHeaderException('List-Unsubscribe requires at least one URI.');
        }

        if ($this->oneClick && $this->httpsUris === []) {
            throw OneClickRequiresHttpsException::missingHttpsUri();
        }

        $headers = [
            'List-Unsubscribe' => $this->formatUriList($uris),
        ];

        if ($this->oneClick) {
            $headers['List-Unsubscribe-Post'] = self::POST_HEADER_VALUE;
        }

        return $headers;
    }

    /**
     * RFC 5322 folded header lines (without trailing CRLF on the last line).
     *
     * @return list<string>
     */
    public function fold(int $maxLineLength = 78): array
    {
        if ($maxLineLength < 20) {
            throw new InvalidHeaderException('Fold length must be at least 20 characters.');
        }

        $lines = [];
        foreach ($this->headers() as $name => $value) {
            foreach ($this->foldHeader($name, $value, $maxLineLength) as $line) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public function uris(): array
    {
        return [...$this->httpsUris, ...$this->httpUris, ...$this->mailtoUris];
    }

    public function isOneClick(): bool
    {
        return $this->oneClick;
    }

    /**
     * @param list<string> $uris
     */
    private function formatUriList(array $uris): string
    {
        $parts = [];
        foreach ($uris as $uri) {
            $parts[] = '<' . $uri . '>';
        }

        return implode(', ', $parts);
    }

    /**
     * @return list<string>
     */
    private function foldHeader(string $name, string $value, int $maxLineLength): array
    {
        $prefix = $name . ': ';
        $unparsed = $prefix . $value;
        if (strlen($unparsed) <= $maxLineLength) {
            return [$unparsed];
        }

        $tokens = preg_split('/,\s*/', $value);
        if ($tokens === false || $tokens === []) {
            return [$unparsed];
        }

        $lines = [];
        $current = $prefix;
        foreach ($tokens as $index => $token) {
            $piece = $index === 0 ? $token : ', ' . $token;
            $candidate = $current === $prefix || str_ends_with($current, ': ')
                ? $current . ltrim($piece, ', ')
                : $current . $piece;

            if ($index > 0 && strlen($candidate) > $maxLineLength) {
                $lines[] = rtrim($current, ' ');
                $current = ' ' . $token;
                continue;
            }

            $current = $index === 0 ? $prefix . $token : $current . $piece;
        }

        $lines[] = $current;

        return $lines;
    }

    private function normalizeHttpUri(string $url, bool $requireHttps): string
    {
        $this->assertNoInjection($url);
        $url = trim($url);
        if ($url === '') {
            throw new InvalidHeaderException('URI must not be empty.');
        }

        if (preg_match('/\s/', $url) === 1) {
            throw new InvalidHeaderException('URI must not contain whitespace.');
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || $parts['host'] === '') {
            throw new InvalidHeaderException(sprintf('URI must be absolute: %s', $url));
        }

        $scheme = strtolower($parts['scheme']);
        if ($requireHttps && $scheme !== 'https') {
            throw new InvalidHeaderException(sprintf('URI must use the https scheme: %s', $url));
        }

        if (!$requireHttps && $scheme !== 'http' && $scheme !== 'https') {
            throw new InvalidHeaderException(sprintf('URI must use http or https: %s', $url));
        }

        if ($this->oneClick && $scheme !== 'https') {
            throw OneClickRequiresHttpsException::httpUriNotAllowed($url);
        }

        return $url;
    }

    private function buildMailtoUri(string $address, ?string $subject): string
    {
        $this->assertNoInjection($address);
        if ($subject !== null) {
            $this->assertNoInjection($subject);
        }

        $address = trim($address);
        if (str_starts_with(strtolower($address), 'mailto:')) {
            $address = substr($address, 7);
        }

        if ($address === '' || !str_contains($address, '@') || str_contains($address, ' ') || str_contains($address, '<') || str_contains($address, '>')) {
            throw new InvalidHeaderException(sprintf('Invalid mailto address: %s', $address));
        }

        $uri = 'mailto:' . $address;
        if ($subject !== null && $subject !== '') {
            $uri .= '?subject=' . rawurlencode($subject);
        }

        return $uri;
    }

    private function assertNoInjection(string $value): void
    {
        if (str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0")) {
            throw new InvalidHeaderException('Header values must not contain CR, LF, or NUL.');
        }
    }
}
