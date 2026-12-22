<?php

namespace Fisal\Otp;

use JsonSerializable;

final class OtpResult implements JsonSerializable
{
    /**
     * @param string $message Fixed English text, kept from 1.0. Use $reason in code and $reason->label() for users.
     */
    public function __construct(
        public readonly bool $status,
        public readonly string $message,
        public readonly ?string $token = null,
        public readonly ?OtpFailure $reason = null,
        public readonly ?int $remaining_attempts = null,
    ) {
    }

    public function jsonSerialize(): array
    {
        return array_filter(get_object_vars($this), fn ($value) => $value !== null);
    }
}
