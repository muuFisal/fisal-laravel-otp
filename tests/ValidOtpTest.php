<?php

namespace Fisal\Otp\Tests;

use Fisal\Otp\Facades\Otp;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Rules\ValidOtp;
use Illuminate\Support\Facades\Validator;

class ValidOtpTest extends TestCase
{
    public function test_it_passes_and_consumes_the_code(): void
    {
        $token = Otp::for('user@example.com', 'login')->generate()->token;
        $rules = ['code' => ['required', new ValidOtp('User@example.com', 'login')]];

        $this->assertTrue(Validator::make(['code' => $token], $rules)->passes());
        $this->assertTrue(Validator::make(['code' => $token], $rules)->fails());
    }

    public function test_it_can_leave_the_code_unconsumed(): void
    {
        $token = Otp::for('user')->generate()->token;

        $this->assertTrue(Validator::make(['code' => $token], ['code' => (new ValidOtp('user'))->withoutConsuming()])->passes());
        $this->assertTrue(Otp::for('user')->check($token)->status);
    }

    public function test_it_does_not_burn_the_code_when_an_earlier_field_failed(): void
    {
        $token = Otp::for('user')->generate()->token;
        $validator = Validator::make(['code' => $token], ['name' => 'required', 'code' => new ValidOtp('user')]);

        $this->assertSame(['name'], array_keys($validator->errors()->toArray()));
        $this->assertTrue(Otp::for('user')->check($token)->status);
    }

    public function test_precognitive_requests_do_not_consume(): void
    {
        $token = Otp::for('user')->generate()->token;
        request()->attributes->set('precognitive', true);

        $this->assertTrue(Validator::make(['code' => $token], ['code' => new ValidOtp('user')])->passes());
        $this->assertTrue(Otp::for('user')->check($token)->status);
    }

    public function test_failures_are_localized_and_do_not_reveal_whether_an_otp_exists(): void
    {
        app()->setLocale('ar');
        $message = fn (string $identifier) => Validator::make(['code' => '000'], ['code' => new ValidOtp($identifier)])->errors()->first('code');
        Otp::for('known')->generate();

        $this->assertSame(trans('otp::otp.failures.invalid', [], 'ar'), $message('known'));
        $this->assertSame($message('known'), $message('unknown'));
    }

    public function test_non_scalar_values_fail_without_using_an_attempt(): void
    {
        Otp::for('user')->generate();

        $this->assertTrue(Validator::make(['code' => ['x']], ['code' => new ValidOtp('user')])->fails());
        $this->assertSame(0, OtpModel::query()->first()->attempts);
    }
}
