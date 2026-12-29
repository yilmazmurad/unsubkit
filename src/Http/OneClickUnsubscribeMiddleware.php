<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class OneClickUnsubscribeMiddleware implements MiddlewareInterface
{
    /** @var (Closure(ServerRequestInterface): bool)|null */
    private ?Closure $matcher;

    /**
     * @param (callable(ServerRequestInterface): bool)|null $matcher
     */
    public function __construct(
        private RequestHandlerInterface $unsubscribeHandler,
        ?callable $matcher = null,
    ) {
        $this->matcher = $matcher === null ? null : Closure::fromCallable($matcher);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->matches($request)) {
            return $this->unsubscribeHandler->handle($request);
        }

        return $handler->handle($request);
    }

    private function matches(ServerRequestInterface $request): bool
    {
        if ($this->matcher === null) {
            return true;
        }

        return ($this->matcher)($request);
    }
}
