<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

interface UnsubscribeListener
{
    /**
     * Persist the unsubscribe. Implementations MUST be idempotent:
     * a second call for the same recipient and list is a successful no-op.
     */
    public function unsubscribe(UnsubscribeRequest $request): void;
}
