<?php

namespace Fisal\Otp\Facades;

use Fisal\Otp\Testing\OtpFake;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Fisal\Otp\PendingOtp for(string $identifier, string|\BackedEnum $purpose = 'default')
 * @method static \Fisal\Otp\OtpResult generate(string $identifier, string $tokenType = 'numeric', int $length = 4, int $validity = 10, string|\BackedEnum $otpType = 'default')
 * @method static bool isValid(string $identifier, string $token, string|\BackedEnum $otpType = 'default')
 * @method static \Fisal\Otp\OtpResult validate(string $identifier, string $token, string|\BackedEnum $otpType = 'default')
 * @method static \Fisal\Otp\OtpResult check(string $identifier, string $token, string|\BackedEnum $otpType = 'default')
 * @method static void assertSent(string $identifier, string|\BackedEnum $purpose = 'default')
 * @method static void assertNotSent(string $identifier, string|\BackedEnum $purpose = 'default')
 * @method static void assertSentTimes(int $times)
 * @method static void assertNothingSent()
 * @method static void assertVerified(string $identifier, string|\BackedEnum $purpose = 'default')
 * @method static void assertNotVerified(string $identifier, string|\BackedEnum $purpose = 'default')
 *
 * @see \Fisal\Otp\Otp
 * @see \Fisal\Otp\Testing\OtpFake
 */
class Otp extends Facade
{
    /** Replace the service in tests. Every generated code is $code, and nothing is stored, sent or throttled. */
    public static function fake(string $code = '123456'): OtpFake
    {
        static::swap($fake = new OtpFake($code));

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return \Fisal\Otp\Otp::class;
    }
}
