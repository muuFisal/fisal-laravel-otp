<?php

namespace Fisal\Otp\Events;

/** A code was accepted and consumed. */
final class OtpVerified
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
    ) {
    }
}
