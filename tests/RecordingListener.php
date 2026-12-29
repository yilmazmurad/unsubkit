<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit\Tests;

use Yilmazmurad\Unsubkit\UnsubscribeListener;
use Yilmazmurad\Unsubkit\UnsubscribeRequest;

final class RecordingListener implements UnsubscribeListener
{
    /** @var list<UnsubscribeRequest> */
    public array $calls = [];

    public function unsubscribe(UnsubscribeRequest $request): void
    {
        $this->calls[] = $request;
    }
}
