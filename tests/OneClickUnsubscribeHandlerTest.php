<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yilmazmurad\Unsubkit\Http\HtmlConfirmationRenderer;
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeHandler;
use Yilmazmurad\Unsubkit\Http\OneClickUnsubscribeMiddleware;
use Yilmazmurad\Unsubkit\KeyRing;
use Yilmazmurad\Unsubkit\SigningKey;
use Yilmazmurad\Unsubkit\TokenPlacement;
use Yilmazmurad\Unsubkit\TokenSigner;
use Yilmazmurad\Unsubkit\UnsubscribeUrl;

final class OneClickUnsubscribeHandlerTest extends TestCase
{
    private const SECRET = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testRfc8058UrlencodedPostUnsubscribes(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $tokenUrl = $url->build('user-1', 'news');

        $request = (new ServerRequest('POST', $tokenUrl))
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new Psr17Factory())->createStream('List-Unsubscribe=One-Click'));

        $response = $handler->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('Location'));
        self::assertCount(1, $listener->calls);
        self::assertSame('user-1', $listener->calls[0]->payload->recipientId);
        self::assertSame('news', $listener->calls[0]->payload->listId);
    }

    public function testRfc8058MultipartPostUnsubscribes(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $tokenUrl = $url->build('user-1', 'news');
        $boundary = '---FormBoundaryjWmhtjORrn';
        $body = "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"List-Unsubscribe\"\r\n"
            . "\r\n"
            . "One-Click\r\n"
            . "--{$boundary}--\r\n";

        $request = (new ServerRequest('POST', $tokenUrl))
            ->withHeader('Content-Type', 'multipart/form-data; boundary=' . $boundary)
            ->withBody((new Psr17Factory())->createStream($body));

        $response = $handler->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $listener->calls);
    }

    public function testParsedBodyIsAccepted(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $request = (new ServerRequest('POST', $url->build('user-1', 'news')))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $listener->calls);
    }

    public function testGetNeverUnsubscribesAndShowsConfirmationForm(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $request = new ServerRequest('GET', $url->build('user-1', 'news'));

        $response = $handler->handle($request);
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(0, $listener->calls);
        self::assertStringContainsString('method="post"', $html);
        self::assertStringContainsString('name="List-Unsubscribe"', $html);
        self::assertStringContainsString('value="One-Click"', $html);
    }

    public function testHeadNeverUnsubscribes(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $response = $handler->handle(new ServerRequest('HEAD', $url->build('user-1', 'news')));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        self::assertCount(0, $listener->calls);
    }

    public function testGetReturns405WhenConfirmationDisabled(): void
    {
        [$handler, $listener, $url] = $this->stack(confirmation: false);
        $response = $handler->handle(new ServerRequest('GET', $url->build('user-1', 'news')));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeaderLine('Allow'));
        self::assertCount(0, $listener->calls);
    }

    public function testIdempotentPostReturns200Twice(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $request = (new ServerRequest('POST', $url->build('user-1', 'news')))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        self::assertSame(200, $handler->handle($request)->getStatusCode());
        self::assertSame(200, $handler->handle($request)->getStatusCode());
        self::assertCount(2, $listener->calls);
    }

    public function testMissingOneClickBodyReturns400(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $request = (new ServerRequest('POST', $url->build('user-1', 'news')))
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody((new Psr17Factory())->createStream('foo=bar'));

        $response = $handler->handle($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertCount(0, $listener->calls);
    }

    public function testMissingTokenReturns400(): void
    {
        [$handler, $listener] = $this->stack();
        $request = (new ServerRequest('POST', 'https://example.com/unsubscribe'))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertCount(0, $listener->calls);
    }

    public function testMalformedTokenReturns400(): void
    {
        [$handler, $listener] = $this->stack();
        $request = (new ServerRequest('POST', 'https://example.com/unsubscribe?token=not-a-token'))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(400, $response->getStatusCode());
        self::assertStringContainsString('malformed_token', (string) $response->getBody());
        self::assertCount(0, $listener->calls);
    }

    public function testBadSignatureReturns403(): void
    {
        [$handler, $listener, $url, $signer] = $this->stack();
        $token = $signer->issue('user-1', 'news');
        $parts = explode('.', $token);
        $parts[2] = ($parts[2][0] === 'A' ? 'B' : 'A') . substr($parts[2], 1);
        $tampered = implode('.', $parts);
        $request = (new ServerRequest('POST', 'https://example.com/unsubscribe?token=' . rawurlencode($tampered)))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertCount(0, $listener->calls);
        unset($url);
    }

    public function testExpiredTokenReturns403(): void
    {
        $clock = new FrozenClock(1_700_000_000);
        [$handler, $listener, $url, $signer] = $this->stack(clock: $clock);
        $token = $signer->issue('user-1', 'news', 5);
        $clock->timestamp = 1_700_000_006;

        $request = (new ServerRequest('POST', $url->buildFromToken($token)))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('expired_token', (string) $response->getBody());
        self::assertCount(0, $listener->calls);
    }

    public function testWrongMethodReturns405WithAllow(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $response = $handler->handle(new ServerRequest('PUT', $url->build('user-1', 'news')));

        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET, HEAD, POST', $response->getHeaderLine('Allow'));
        self::assertCount(0, $listener->calls);
    }

    public function testPathTokenPlacementWorks(): void
    {
        [$handler, $listener, $url] = $this->stack(placement: TokenPlacement::Path);
        $request = (new ServerRequest('POST', $url->build('user-1', 'news')))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $listener->calls);
    }

    public function testSuccessBodyCanBeConfigured(): void
    {
        [$handler, , $url] = $this->stack(successBody: 'Unsubscribed');
        $request = (new ServerRequest('POST', $url->build('user-1', 'news')))
            ->withParsedBody(['List-Unsubscribe' => 'One-Click']);

        $response = $handler->handle($request);

        self::assertSame('Unsubscribed', (string) $response->getBody());
    }

    public function testMiddlewareDelegatesMatchingRequests(): void
    {
        [$handler, $listener, $url] = $this->stack();
        $middleware = new OneClickUnsubscribeMiddleware(
            $handler,
            static fn (ServerRequestInterface $request): bool => str_starts_with($request->getUri()->getPath(), '/unsubscribe'),
        );

        $fallback = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return (new Psr17Factory())->createResponse(418);
            }
        };

        $matched = $middleware->process(
            (new ServerRequest('POST', $url->build('user-1', 'news')))
                ->withParsedBody(['List-Unsubscribe' => 'One-Click']),
            $fallback,
        );
        $unmatched = $middleware->process(new ServerRequest('GET', 'https://example.com/other'), $fallback);

        self::assertSame(200, $matched->getStatusCode());
        self::assertSame(418, $unmatched->getStatusCode());
        self::assertCount(1, $listener->calls);
    }

    public function testGetWithInvalidTokenDoesNotUnsubscribe(): void
    {
        [$handler, $listener] = $this->stack();
        $response = $handler->handle(new ServerRequest('GET', 'https://example.com/unsubscribe?token=bad'));

        self::assertSame(400, $response->getStatusCode());
        self::assertCount(0, $listener->calls);
    }

    /**
     * @return array{0: OneClickUnsubscribeHandler, 1: RecordingListener, 2: UnsubscribeUrl, 3: TokenSigner}
     */
    private function stack(
        bool $confirmation = true,
        ?FrozenClock $clock = null,
        TokenPlacement $placement = TokenPlacement::Query,
        string $successBody = '',
    ): array {
        $clock ??= new FrozenClock(1_700_000_000);
        $signer = new TokenSigner(new KeyRing(new SigningKey('k1', self::SECRET)), $clock);
        $url = new UnsubscribeUrl($signer, 'https://example.com/unsubscribe', $placement);
        $listener = new RecordingListener();
        $factory = new Psr17Factory();
        $renderer = $confirmation ? new HtmlConfirmationRenderer($factory, $factory) : null;

        $handler = new OneClickUnsubscribeHandler(
            $signer,
            $listener,
            $url,
            $factory,
            $factory,
            $renderer,
            successBody: $successBody,
        );

        return [$handler, $listener, $url, $signer];
    }
}
