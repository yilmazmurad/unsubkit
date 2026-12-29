<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

/**
 * Audits List-Unsubscribe / List-Unsubscribe-Post headers for RFC 2369 and RFC 8058.
 *
 * DKIM coverage of both headers cannot be checked from header text alone.
 */
final class Auditor
{
    private const MAX_URIS = 2;

    /**
     * @param array<string, string|list<string>>|string $headers
     */
    public function audit(array|string $headers): AuditReport
    {
        $parsed = is_string($headers) ? $this->parseRawHeaders($headers) : $this->normalizeHeaderMap($headers);

        $issues = [];
        $unsubscribeValues = $parsed['list-unsubscribe'] ?? [];
        $postValues = $parsed['list-unsubscribe-post'] ?? [];

        if (count($unsubscribeValues) > 1) {
            $issues[] = new AuditIssue(
                AuditSeverity::Warning,
                'duplicate_list_unsubscribe',
                'RFC 2369 allows only one List-Unsubscribe header field.',
            );
        }
        if (count($postValues) > 1) {
            $issues[] = new AuditIssue(
                AuditSeverity::Warning,
                'duplicate_list_unsubscribe_post',
                'Multiple List-Unsubscribe-Post header fields were found.',
            );
        }

        $listUnsubscribe = $unsubscribeValues[0] ?? null;
        $listUnsubscribePost = $postValues[0] ?? null;

        if ($listUnsubscribe === null || trim($listUnsubscribe) === '') {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'missing_list_unsubscribe',
                'List-Unsubscribe header is missing.',
            );

            return new AuditReport($issues, [], $listUnsubscribe, $listUnsubscribePost);
        }

        if ($this->containsInjection($listUnsubscribe) || ($listUnsubscribePost !== null && $this->containsInjection($listUnsubscribePost))) {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'header_injection',
                'Header contains CR, LF, or NUL characters.',
            );
        }

        $uris = $this->extractUris($listUnsubscribe, $issues);
        $https = [];
        $http = [];
        $mailto = [];

        foreach ($uris as $uri) {
            $scheme = strtolower((string) parse_url($uri, PHP_URL_SCHEME));
            if ($scheme === 'https') {
                $https[] = $uri;
            } elseif ($scheme === 'http') {
                $http[] = $uri;
                $issues[] = new AuditIssue(
                    AuditSeverity::Error,
                    'http_uri',
                    sprintf('HTTP URI is not allowed for one-click unsubscribe: %s', $uri),
                );
            } elseif ($scheme === 'mailto') {
                $mailto[] = $uri;
            } elseif ($scheme === '') {
                $issues[] = new AuditIssue(
                    AuditSeverity::Error,
                    'relative_uri',
                    sprintf('URI must be absolute: %s', $uri),
                );
            }
        }

        if ($https === []) {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'missing_https_uri',
                'List-Unsubscribe must contain at least one https URI for RFC 8058 one-click.',
            );
        }

        if ($https === [] && $http === [] && $mailto !== []) {
            $issues[] = new AuditIssue(
                AuditSeverity::Warning,
                'mailto_only',
                'mailto-only List-Unsubscribe satisfies RFC 2369 but not Gmail/Yahoo one-click bulk-sender rules.',
            );
        }

        if (count($uris) > self::MAX_URIS) {
            $issues[] = new AuditIssue(
                AuditSeverity::Warning,
                'too_many_uris',
                sprintf('List-Unsubscribe contains %d URIs; one https URI plus an optional mailto is typical.', count($uris)),
            );
        }

        if ($listUnsubscribePost === null || trim($listUnsubscribePost) === '') {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'missing_post_header',
                'List-Unsubscribe-Post header is missing.',
            );
        } elseif (trim($listUnsubscribePost) !== ListUnsubscribe::POST_HEADER_VALUE) {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'invalid_post_header',
                sprintf('List-Unsubscribe-Post must be exactly "%s".', ListUnsubscribe::POST_HEADER_VALUE),
            );
        }

        return new AuditReport($issues, $uris, $listUnsubscribe, $listUnsubscribePost);
    }

    /**
     * @param array<string, string|list<string>> $headers
     * @return array<string, list<string>>
     */
    private function normalizeHeaderMap(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $key = strtolower($name);
            $values = is_array($value) ? $value : [$value];
            foreach ($values as $item) {
                $normalized[$key][] = $this->unfold($item);
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, list<string>>
     */
    private function parseRawHeaders(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $headerBlock = explode("\n\n", $raw, 2)[0];
        $unfolded = preg_replace("/\n[ \t]+/", ' ', $headerBlock) ?? $headerBlock;
        $lines = explode("\n", $unfolded);

        $headers = [];
        foreach ($lines as $line) {
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))][] = trim($value);
        }

        return $headers;
    }

    private function unfold(string $value): string
    {
        $value = str_replace("\r\n", "\n", $value);

        return trim(preg_replace("/\n[ \t]+/", ' ', $value) ?? $value);
    }

    /**
     * @param list<AuditIssue> $issues
     * @return list<string>
     */
    private function extractUris(string $header, array &$issues): array
    {
        $uris = [];
        $length = strlen($header);
        $i = 0;
        $sawUri = false;

        while ($i < $length) {
            $char = $header[$i];
            if ($char === ' ' || $char === "\t" || $char === ',') {
                ++$i;
                continue;
            }

            if ($char === '(') {
                $i = $this->skipComment($header, $i);
                continue;
            }

            if ($char === '<') {
                $end = strpos($header, '>', $i + 1);
                if ($end === false) {
                    $issues[] = new AuditIssue(
                        AuditSeverity::Error,
                        'malformed_uri_list',
                        'Unclosed angle bracket in List-Unsubscribe.',
                    );
                    break;
                }

                $inside = substr($header, $i + 1, $end - $i - 1);
                $inside = $this->stripComments($inside);
                if (preg_match('/\s/', $inside) === 1) {
                    $issues[] = new AuditIssue(
                        AuditSeverity::Warning,
                        'whitespace_in_uri',
                        sprintf('URI contains whitespace: %s', trim($inside)),
                    );
                }
                $uri = preg_replace('/\s+/', '', $inside) ?? $inside;
                if ($uri !== '') {
                    $uris[] = $uri;
                    $sawUri = true;
                }
                $i = $end + 1;
                continue;
            }

            if ($sawUri) {
                $issues[] = new AuditIssue(
                    AuditSeverity::Warning,
                    'trailing_content',
                    'Unexpected content after a List-Unsubscribe URI.',
                );
            } else {
                $issues[] = new AuditIssue(
                    AuditSeverity::Error,
                    'malformed_uri_list',
                    'List-Unsubscribe content does not start with an angle-bracketed URI.',
                );
            }
            break;
        }

        if ($uris === []) {
            $issues[] = new AuditIssue(
                AuditSeverity::Error,
                'no_uris',
                'List-Unsubscribe does not contain any angle-bracketed URIs.',
            );
        }

        return $uris;
    }

    private function skipComment(string $header, int $start): int
    {
        $depth = 0;
        $length = strlen($header);
        for ($i = $start; $i < $length; ++$i) {
            if ($header[$i] === '(') {
                ++$depth;
            } elseif ($header[$i] === ')') {
                --$depth;
                if ($depth === 0) {
                    return $i + 1;
                }
            }
        }

        return $length;
    }

    private function stripComments(string $value): string
    {
        $result = '';
        $depth = 0;
        $length = strlen($value);
        for ($i = 0; $i < $length; ++$i) {
            $char = $value[$i];
            if ($char === '(') {
                ++$depth;
                continue;
            }
            if ($char === ')' && $depth > 0) {
                --$depth;
                continue;
            }
            if ($depth === 0) {
                $result .= $char;
            }
        }

        return $result;
    }

    private function containsInjection(string $value): bool
    {
        return str_contains($value, "\r") || str_contains($value, "\n") || str_contains($value, "\0");
    }
}
