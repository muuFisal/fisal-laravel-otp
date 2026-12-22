<?php

namespace Fisal\Otp\Events;

/** A code was handed to the notification channels. The code itself is never part of an event. */
final class OtpSent
{
    public function __construct(
        public readonly string $identifier,
        public readonly string $purpose,
    ) {
    }
}
