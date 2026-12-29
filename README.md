**English** | [Türkçe](README.tr.md)

# unsubkit

[![CI](https://github.com/yilmazmurad/unsubkit/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/unsubkit/actions/workflows/ci.yml)

Framework-agnostic PHP 8.3+ toolkit for **RFC 8058 one-click unsubscribe** and **RFC 2369 `List-Unsubscribe`**.

## Why

Since 2024, Gmail and Yahoo require bulk senders to support one-click unsubscribe:

- `List-Unsubscribe` must include an **https** URI
- `List-Unsubscribe-Post: List-Unsubscribe=One-Click` must be present
- The HTTPS endpoint must unsubscribe on `POST` with body `List-Unsubscribe=One-Click` and **must not** require another click
- The message must carry a DKIM signature that covers both headers

RFC 2369 already defined `List-Unsubscribe` (typically `mailto:` and optional HTTP URIs). RFC 8058 adds the one-click POST signal so mailbox providers can unsubscribe a recipient without fetching a confirmation page.

`unsubkit` covers header building, stateless signed tokens, a PSR-15 POST endpoint, and a compliance auditor. It does not send mail and does not depend on Laravel, Symfony, Magento, or any other framework.

## Features

- `ListUnsubscribe` builder: https / mailto URIs, optional one-click POST header, RFC 5322 folding
- HMAC-SHA256 `TokenSigner` with a key ring (`kid`) for rotation
- `UnsubscribeUrl` helper (query parameter or path segment)
- PSR-15 `OneClickUnsubscribeHandler` and optional middleware
- GET/HEAD never unsubscribe; default confirmation page POSTs the RFC 8058 body
- `Auditor` for existing `List-Unsubscribe` / `List-Unsubscribe-Post` headers
- CLI: `bin/unsubkit-audit`

## Requirements

- PHP >= 8.3
- PSR-7 / PSR-15 / PSR-17 interfaces (`psr/http-message`, `psr/http-server-handler`, `psr/http-server-middleware`, `psr/http-factory`)

Runtime dependencies are those PSR interfaces only.

## Installation

This package is **not** published on Packagist. Install it from the GitHub VCS repository.

Add the repository, then require the package:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/yilmazmurad/unsubkit"
        }
    ],
    "require": {
        "yilmazmurad/unsubkit": "^1.0"
    }
}
```

```bash
composer require yilmazmurad/unsubkit:^1.0
```

The maintainer tags `v1.0.0` after the first release. Until that tag exists, Composer may need `"minimum-stability": "dev"` or a branch constraint such as `dev-main`.

## Usage

### 1. Build List-Unsubscribe headers

```php
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$headers = ListUnsubscribe::create()
    ->withHttps('https://example.com/unsubscribe?token=' . $token)
    ->withMailto('leave@example.com', 'unsubscribe')
    ->oneClick()
    ->headers();

// [
//   'List-Unsubscribe' => '<https://example.com/unsubscribe?token=...>, <mailto:leave@example.com?subject=unsubscribe>',
//   'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
// ]
```

HTTPS URIs are emitted first. Mailto subjects are percent-encoded. One-click mode requires at least one https URI and rejects `http://` URLs, CR/LF injection, and relative URIs.

Folded lines for raw message builders (`<= 78` characters when the URI list can be split between commas):

```php
foreach (ListUnsubscribe::create()->withHttps($url)->oneClick()->fold() as $line) {
    $raw .= $line . "\r\n";
}
```

#### Symfony Mailer

```php
use Symfony\Component\Mime\Email;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$headers = ListUnsubscribe::create()
    ->withHttps($unsubscribeUrl)
    ->withMailto('leave@example.com', 'unsubscribe')
    ->oneClick()
    ->headers();

$email = (new Email())->subject('Hello');
foreach ($headers as $name => $value) {
    $email->getHeaders()->addTextHeader($name, $value);
}
```

#### PHPMailer

```php
use PHPMailer\PHPMailer\PHPMailer;
use Yilmazmurad\Unsubkit\ListUnsubscribe;

$mail = new PHPMailer(true);
foreach (ListUnsubscribe::create()->withHttps($unsubscribeUrl)->oneClick()->headers() as $name => $value) {
    $mail->addCustomHeader($name, $value);
}
```

`unsubkit` does not depend on Symfony Mailer or PHPMailer.

### 2. Stateless signed tokens

The unsubscribe URI must identify the recipient and the list. RFC 8058 recommends a hard-to-forge component. `TokenSigner` issues HMAC-SHA256 tokens (base64url) with recipient id, list/topic id, issued-at, and optional expiry.

```php
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\TokenSigner;
use Yilmazmurad\Unsubkit\UnsubscribeUrl;

$keys = new KeyRing(
    new SigningKey('2026-12', getenv('UNSUB_KEY_CURRENT')), // >= 32 bytes
    [new SigningKey('2026-06', getenv('UNSUB_KEY_PREVIOUS'))],
);

$signer = new TokenSigner($keys);
$token = $signer->issue('user-42', 'newsletter', ttlSeconds: 60 * 60 * 24 * 30);

$url = new UnsubscribeUrl($signer, 'https://example.com/unsubscribe');
$https = $url->build('user-42', 'newsletter', ttlSeconds: 60 * 60 * 24 * 30);
// https://example.com/unsubscribe?token=...

$pathUrl = new UnsubscribeUrl(
    $signer,
    'https://example.com/unsubscribe',
    \Yilmazmurad\Unsubkit\TokenPlacement::Path,
);
// https://example.com/unsubscribe/<token>
```

Verification uses `hash_equals`. Failures are typed: `MalformedTokenException`, `InvalidSignatureException`, `UnknownKeyIdException`, `ExpiredTokenException`. `tryVerify()` returns a `TokenVerificationResult` instead of throwing.

Sign with the current key; verify with any key still on the ring. Rotate by moving the old current key into the previous-keys list.

### 3. PSR-15 one-click endpoint

POST with `Content-Type: application/x-www-form-urlencoded` **or** `multipart/form-data` and body field `List-Unsubscribe=One-Click` verifies the token, calls your listener, and returns **200**. The handler never redirects.

GET and HEAD **never** unsubscribe. Link scanners and prefetchers hit GET. The default renderer returns a minimal HTML form that POSTs the same one-click body. Pass `confirmationRenderer: null` to answer GET with 405.

```php
use Nyholm\Psr7\Factory\Psr17Factory; // or any PSR-17 implementation
use Yilmazmurad\Unsubkit\Http\HtmlConfirmationRenderer;
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeHandler;
use Yilmazmurad\Unsubkit\UnsubscribeListener;
use Yilmazmurad\Unsubkit\UnsubscribeRequest;

$listener = new class implements UnsubscribeListener {
    public function unsubscribe(UnsubscribeRequest $request): void
    {
        // MUST be idempotent: a second POST for the same recipient/list is a no-op success.
        // $request->payload->recipientId, $request->payload->listId
    }
};

$factory = new Psr17Factory();
$handler = new OneClickUnsubscribeHandler(
    signer: $signer,
    listener: $listener,
    tokenExtractor: $url,
    responseFactory: $factory,
    streamFactory: $factory,
    confirmationRenderer: new HtmlConfirmationRenderer($factory, $factory),
);
```

Slim-style:

```php
$app->map(['GET', 'HEAD', 'POST'], '/unsubscribe', $handler);
```

Mezzio / any PSR-15 pipeline:

```php
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeMiddleware;

$app->pipe('/unsubscribe', new OneClickUnsubscribeMiddleware($handler));
```

Behaviour summary:

| Condition | Status |
| --- | --- |
| Valid one-click POST | 200, empty or tiny body, never a redirect |
| GET/HEAD with confirmation enabled | 200 HTML form (HEAD has empty body) |
| GET with confirmation disabled | 405 `Allow: POST` |
| Other methods | 405 with `Allow` |
| Missing/invalid one-click body | 400 |
| Missing or malformed token | 400 |
| Bad signature, unknown `kid`, expired | 403 |
| Wrong method | 405 |

Error responses use `application/problem+json`. Inject a custom `ErrorResponder` to change that.

The handler reads a parsed body when the framework already parsed it, otherwise it parses the raw stream.

### 4. Compliance auditor

```php
use Yilmazmurad\Unsubkit\Auditor;

$report = (new Auditor())->audit($rawHeaders); // string or array of headers
echo $report->format();
if ($report->hasErrors()) {
    // missing header, no https URI, http URI, missing/wrong Post header, injection, ...
}
```

The auditor unfolds RFC 5322 headers, accepts multiple URIs, and ignores comments. Typical findings:

- **error**: missing `List-Unsubscribe`, no https URI, `http` URI, missing or wrong `List-Unsubscribe-Post`, CR/LF injection, relative URI
- **warning**: mailto-only (valid RFC 2369, not Gmail/Yahoo one-click), whitespace inside angle brackets, more than two URIs, duplicate header fields

DKIM **must** cover both `List-Unsubscribe` and `List-Unsubscribe-Post`. This library cannot check DKIM from header text alone.

### 5. CLI

```bash
php bin/unsubkit-audit message-headers.txt
php bin/unsubkit-audit < message-headers.txt
```

Exit code `0` means no errors (warnings allowed). Exit code `1` means at least one error. Exit code `2` means the input could not be read.

## Security notes

- **GET never unsubscribes.** Prefetchers and security scanners must not remove recipients.
- Tokens are HMAC-signed. Keep keys secret, use at least 32 bytes, and rotate with `kid`.
- One-click POST requests do not include cookies or HTTP auth. The signed token in the URI is the authenticator.
- The listener must be idempotent; mailbox providers may retry POST.
- Do not put raw email addresses in the URI if you can avoid it; use opaque recipient ids.
- DKIM must cover `List-Unsubscribe` and `List-Unsubscribe-Post`.

## Testing

```bash
composer install
composer test
composer stan
composer lint
composer validate --strict
```

CI runs the same checks on PHP 8.3, 8.4, and 8.5.

## License

MIT. Copyright (c) 2026 Murat Yılmaz. See [LICENSE](LICENSE).
