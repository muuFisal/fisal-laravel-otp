<?php

namespace Fisal\Otp;

enum OtpFailure: string
{
    case NotFound = 'not_found';
    case Expired = 'expired';
    case Invalid = 'invalid';
    case Locked = 'locked';

    /**
     * Localized text that is safe to show: "not found" reads the same as "invalid",
     * so it does not reveal whether a code was ever requested.
     */
    public function label(): string
    {
        return (string) trans("otp::otp.failures.{$this->value}");
    }
}
