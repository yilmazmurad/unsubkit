<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Yilmazmurad\Unsubkit\TokenPayload;

final readonly class HtmlConfirmationRenderer implements ConfirmationRenderer
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private string $title = 'Unsubscribe',
        private string $buttonLabel = 'Unsubscribe',
    ) {
    }

    public function render(ServerRequestInterface $request, ?TokenPayload $payload): ResponseInterface
    {
        $action = htmlspecialchars((string) $request->getUri(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = htmlspecialchars($this->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $button = htmlspecialchars($this->buttonLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $list = $payload === null
            ? ''
            : '<p>List: ' . htmlspecialchars($payload->listId, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{$title}</title>
</head>
<body>
    <h1>{$title}</h1>
    {$list}
    <p>Confirm that you want to unsubscribe. This page does not unsubscribe you until you submit the form.</p>
    <form method="post" action="{$action}">
        <input type="hidden" name="List-Unsubscribe" value="One-Click">
        <button type="submit">{$button}</button>
    </form>
</body>
</html>
HTML;

        return $this->responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'text/html; charset=UTF-8')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streamFactory->createStream($html));
    }
}
