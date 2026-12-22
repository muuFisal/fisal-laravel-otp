<?php

namespace Fisal\Otp\Events;

/** The attempts limit was reached. Dispatched after the matching OtpFailed. */
final class OtpLocked
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
    ) {
    }
}
