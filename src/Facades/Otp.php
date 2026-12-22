<?php

namespace Fisal\Otp\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static object generate(string $identifier, string $tokenType = 'numeric', int $length = 4, int $validity = 10, string $otpType = 'default')
 * @method static bool isValid(string $identifier, string $token, string $otpType = 'default')
 * @method static object validate(string $identifier, string $token, string $otpType = 'default')
 *
 * @see \Fisal\Otp\Otp
 */
class Otp extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Fisal\Otp\Otp::class;
    }
}
