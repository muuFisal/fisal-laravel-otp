<?php

namespace Fisal\Otp\Rules;

use BackedEnum;
use Fisal\Otp\Facades\Otp;
use Fisal\Otp\OtpFailure;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Contracts\Validation\ValidatorAwareRule;

/**
 * Verifies and consumes a code. Put it on the last field: the code is not consumed when an earlier field failed.
 */
class ValidOtp implements Rule, ValidatorAwareRule
{
    private bool $consume = true;

    private OtpFailure $reason = OtpFailure::Invalid;

    /** @var \Illuminate\Validation\Validator|null */
    private $validator = null;

    public function __construct(
        private readonly string $identifier,
        private readonly string|BackedEnum $purpose = 'default',
    ) {
    }

    /** Only check the code; you must call verify() yourself, or it stays usable until it expires. */
    public function withoutConsuming(): static
    {
        $this->consume = false;

        return $this;
    }

    public function setValidator($validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    public function passes($attribute, $value): bool
    {
        if (! is_string($value) && ! is_int($value)) {
            $this->reason = OtpFailure::Invalid;

            return false;
        }

        $otp = Otp::for($this->identifier, $this->purpose);
        $result = $this->shouldConsume() ? $otp->verify((string) $value) : $otp->check((string) $value);
        $this->reason = $result->reason ?? OtpFailure::Invalid;

        return $result->status;
    }

    public function message(): string
    {
        return $this->reason->label();
    }

    private function shouldConsume(): bool
    {
        return $this->consume
            && ! request()->attributes->get('precognitive', false)
            && ! $this->validator?->errors()->isNotEmpty();
    }
}
