<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

final readonly class ProblemJsonErrorResponder implements ErrorResponder
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    public function respond(int $status, string $error, string $detail, array $headers = []): ResponseInterface
    {
        $body = json_encode(
            [
                'type' => 'about:blank',
                'title' => $error,
                'status' => $status,
                'detail' => $detail,
            ],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );

        $response = $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withBody($this->streamFactory->createStream($body));

        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
