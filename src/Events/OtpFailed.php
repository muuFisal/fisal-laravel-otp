<?php

namespace Fisal\Otp\Events;

/** A code was rejected. */
final class OtpFailed
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
        public readonly \Fisal\Otp\OtpFailure $reason,
    ) {
    }
}
