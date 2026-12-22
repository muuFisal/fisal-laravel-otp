<?php

namespace Fisal\Otp\Exceptions;

use Illuminate\Http\Exceptions\ThrottleRequestsException;

/** Rendered by Laravel as a 429 response with a Retry-After header. */
class OtpThrottledException extends ThrottleRequestsException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct(
            (string) trans('otp::otp.throttled', ['seconds' => $retryAfter]),
            null,
            ['Retry-After' => $retryAfter]
        );
    }
}
