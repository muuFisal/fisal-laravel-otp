<?php

namespace Fisal\Otp\Testing;

use BackedEnum;
use Fisal\Otp\Otp;
use Fisal\Otp\OtpFailure;
use Fisal\Otp\OtpResult;
use Fisal\Otp\PendingOtp;
use Fisal\Otp\Support\Purpose;
use PHPUnit\Framework\Assert;

/** In-memory replacement: every code is the same known one, nothing is stored, sent or throttled. */
class OtpFake extends Otp
{
    /** @var array<string, true> */
    private array $active = [];

    /** @var list<string> */
    private array $sent = [];

    /** @var array<string, true> */
    private array $verified = [];

    public function __construct(private readonly string $code = '123456')
    {
    }

    public function generate(
        string $identifier,
        string $tokenType = 'numeric',
        int $length = 4,
        int $validity = 10,
        string|BackedEnum $otpType = 'default'
    ): OtpResult {
        $this->active[$this->key($identifier, $otpType)] = true;

        return new OtpResult(true, 'OTP generated', $this->code);
    }

    public function validate(string $identifier, string $token, string|BackedEnum $otpType = 'default'): OtpResult
    {
        $result = $this->check($identifier, $token, $otpType);

        if ($result->status) {
            $key = $this->key($identifier, $otpType);
            unset($this->active[$key]);
            $this->verified[$key] = true;
        }

        return $result;
    }

    public function check(string $identifier, string $token, string|BackedEnum $otpType = 'default'): OtpResult
    {
        return match (true) {
            ! isset($this->active[$this->key($identifier, $otpType)]) => new OtpResult(false, 'OTP does not exist', reason: OtpFailure::NotFound),
            $token !== $this->code => new OtpResult(false, 'OTP is not valid', reason: OtpFailure::Invalid),
            default => new OtpResult(true, 'OTP is valid'),
        };
    }

    public function assertSent(string $identifier, string|BackedEnum $purpose = 'default'): void
    {
        Assert::assertContains($this->normalizedKey($identifier, $purpose), $this->sent, "No OTP was sent to [{$identifier}].");
    }

    public function assertNotSent(string $identifier, string|BackedEnum $purpose = 'default'): void
    {
        Assert::assertNotContains($this->normalizedKey($identifier, $purpose), $this->sent, "An OTP was sent to [{$identifier}].");
    }

    public function assertSentTimes(int $times): void
    {
        Assert::assertCount($times, $this->sent);
    }

    public function assertNothingSent(): void
    {
        $this->assertSentTimes(0);
    }

    public function assertVerified(string $identifier, string|BackedEnum $purpose = 'default'): void
    {
        Assert::assertArrayHasKey($this->normalizedKey($identifier, $purpose), $this->verified, "No OTP was verified for [{$identifier}].");
    }

    public function assertNotVerified(string $identifier, string|BackedEnum $purpose = 'default'): void
    {
        Assert::assertArrayNotHasKey($this->normalizedKey($identifier, $purpose), $this->verified, "An OTP was verified for [{$identifier}].");
    }

    /** @internal */
    public function recordSent(string $identifier, string $purpose): void
    {
        $this->sent[] = $this->key($identifier, $purpose);
    }

    protected function pending(string $identifier, string $purpose): PendingOtp
    {
        return new class($this, $identifier, $purpose) extends PendingOtp {
            protected function countSend(): void
            {
            }

            protected function deliver(mixed $notifiable, string $token): void
            {
                /** @var OtpFake $fake */
                $fake = $this->otp;
                $fake->recordSent($this->identifier, $this->purpose);
            }
        };
    }

    private function normalizedKey(string $identifier, string|BackedEnum $purpose): string
    {
        return $this->key($this->normalize($identifier), $purpose);
    }

    private function key(string $identifier, string|BackedEnum $purpose): string
    {
        return Purpose::name($purpose) . '|' . $identifier;
    }
}
