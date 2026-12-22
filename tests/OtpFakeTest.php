<?php

namespace Fisal\Otp\Tests;

use Fisal\Otp\Facades\Otp;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Otp as OtpService;
use Fisal\Otp\OtpFailure;
use Fisal\Otp\Tests\Fixtures\Purpose;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\AssertionFailedError;

class OtpFakeTest extends TestCase
{
    public function test_it_records_sends_without_notifications_database_or_throttling(): void
    {
        Notification::fake();
        Otp::fake();

        Otp::for('User@example.com', Purpose::Login)->send();
        Otp::for('user@example.com', Purpose::Login)->send();

        Notification::assertNothingSent();
        $this->assertSame(0, OtpModel::query()->count());
        Otp::assertSent('user@example.com', Purpose::Login);
        Otp::assertSentTimes(2);
        Otp::assertNotSent('user@example.com', 'other');
        Otp::assertNotVerified('user@example.com', Purpose::Login);
    }

    public function test_the_known_code_verifies_once_for_the_right_identifier(): void
    {
        Otp::fake('654321');
        Otp::for('user', 'login')->generate();

        $this->assertSame(OtpFailure::Invalid, Otp::for('user', 'login')->verify('000000')->reason);
        $this->assertSame(OtpFailure::NotFound, Otp::for('other', 'login')->verify('654321')->reason);
        $this->assertTrue(Otp::for('user', 'login')->check('654321')->status);
        $this->assertTrue(Otp::for('user', 'login')->verify('654321')->status);
        $this->assertFalse(Otp::for('user', 'login')->verify('654321')->status);
        Otp::assertVerified('user', 'login');
    }

    public function test_it_replaces_the_injected_service(): void
    {
        $fake = Otp::fake('1234');

        $this->assertSame($fake, app(OtpService::class));
        $this->assertSame('1234', app(OtpService::class)->generate('user')->token);
        $this->assertTrue(app(OtpService::class)->validate('user', '1234')->status);
        Otp::assertNothingSent();
    }

    public function test_assertions_fail_when_they_should(): void
    {
        Otp::fake();

        $this->expectException(AssertionFailedError::class);
        Otp::assertSent('user');
    }
}
