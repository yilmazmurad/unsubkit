<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yilmazmurad\Unsubkit\Exception\ExpiredTokenException;
use Yilmazmurad\Unsubkit\Exception\InvalidSignatureException;
use Yilmazmurad\Unsubkit\Exception\MalformedTokenException;
use Yilmazmurad\Unsubkit\Exception\TokenException;
use Yilmazmurad\Unsubkit\Exception\UnknownKeyIdException;
use Yilmazmurad\Unsubkit\TokenSigner;
use Yilmazmurad\Unsubkit\UnsubscribeListener;
use Yilmazmurad\Unsubkit\UnsubscribeRequest;

final readonly class OneClickUnsubscribeHandler implements RequestHandlerInterface
{
    public function __construct(
        private TokenSigner $signer,
        private UnsubscribeListener $listener,
        private TokenExtractor $tokenExtractor,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private ?ConfirmationRenderer $confirmationRenderer = null,
        private ?ErrorResponder $errorResponder = null,
        private OneClickBodyParser $bodyParser = new OneClickBodyParser(),
        private string $successBody = '',
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $method = strtoupper($request->getMethod());

        return match ($method) {
            'GET', 'HEAD' => $this->handleSafeMethod($request, $method),
            'POST' => $this->handlePost($request),
            default => $this->methodNotAllowed(),
        };
    }

    private function handleSafeMethod(ServerRequestInterface $request, string $method): ResponseInterface
    {
        if ($this->confirmationRenderer === null) {
            return $this->methodNotAllowed();
        }

        $payload = null;
        $token = $this->tokenExtractor->extract($request);
        if (is_string($token) && $token !== '') {
            try {
                $payload = $this->signer->verify($token);
            } catch (TokenException $e) {
                return $this->tokenError($e);
            }
        }

        $response = $this->confirmationRenderer->render($request, $payload);
        if ($method === 'HEAD') {
            return $response->withBody($this->streamFactory->createStream(''));
        }

        return $response;
    }

    private function handlePost(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->bodyParser->isOneClick($request)) {
            return $this->error(400, 'invalid_body', 'POST body must be List-Unsubscribe=One-Click.');
        }

        $token = $this->tokenExtractor->extract($request);
        if ($token === null || $token === '') {
            return $this->error(400, 'missing_token', 'Unsubscribe token is missing.');
        }

        try {
            $payload = $this->signer->verify($token);
        } catch (TokenException $e) {
            return $this->tokenError($e);
        }

        $this->listener->unsubscribe(new UnsubscribeRequest($payload, $token, $request));

        $response = $this->responseFactory->createResponse(200)
            ->withHeader('Cache-Control', 'no-store');

        if ($this->successBody !== '') {
            $response = $response
                ->withHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->withBody($this->streamFactory->createStream($this->successBody));
        }

        return $response;
    }

    private function tokenError(TokenException $exception): ResponseInterface
    {
        return match (true) {
            $exception instanceof MalformedTokenException => $this->error(400, 'malformed_token', $exception->getMessage()),
            $exception instanceof InvalidSignatureException => $this->error(403, 'bad_signature', $exception->getMessage()),
            $exception instanceof UnknownKeyIdException => $this->error(403, 'unknown_kid', $exception->getMessage()),
            $exception instanceof ExpiredTokenException => $this->error(403, 'expired_token', $exception->getMessage()),
            default => $this->error(400, 'invalid_token', $exception->getMessage()),
        };
    }

    private function methodNotAllowed(): ResponseInterface
    {
        $allow = $this->confirmationRenderer === null ? 'POST' : 'GET, HEAD, POST';

        return $this->error(405, 'method_not_allowed', 'Method not allowed.', ['Allow' => $allow]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function error(int $status, string $error, string $detail, array $headers = []): ResponseInterface
    {
        $responder = $this->errorResponder ?? new ProblemJsonErrorResponder($this->responseFactory, $this->streamFactory);

        return $responder->respond($status, $error, $detail, $headers);
    }
}
