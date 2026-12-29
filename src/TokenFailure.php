<?php

declare(strict_types=1);

namespace Yilmazmurad\Unsubkit;

enum TokenFailure: string
{
    case Malformed = 'malformed';
    case BadSignature = 'bad_signature';
    case UnknownKeyId = 'unknown_kid';
    case Expired = 'expired';
}
