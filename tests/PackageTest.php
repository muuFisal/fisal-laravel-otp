<?php

namespace Fisal\Otp\Tests;

use Carbon\Carbon;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Otp as OtpService;
use Fisal\Otp\OtpServiceProvider;
use Illuminate\Support\ServiceProvider;
use Otp;

class PackageTest extends TestCase
{
    public function test_readme_example_works_through_the_discovered_alias(): void
    {
        $result = Otp::generate(
            identifier: '201001234567',
            tokenType: 'numeric',
            length: 6,
            validity: 5,
            otpType: 'login'
        );

        $this->assertTrue(Otp::isValid('201001234567', $result->token, 'login'));
        $this->assertTrue(Otp::validate(
            identifier: '201001234567',
            token: $result->token,
            otpType: 'login'
        )->status);
    }

    public function test_service_is_a_singleton(): void
    {
        $this->assertSame(app(OtpService::class), app(OtpService::class));
    }

    public function test_config_and_migrations_are_publishable(): void
    {
        $this->assertCount(1, ServiceProvider::pathsToPublish(OtpServiceProvider::class, 'otp-config'));
        $this->assertCount(1, ServiceProvider::pathsToPublish(OtpServiceProvider::class, 'otp-migrations'));
    }

    public function test_clean_command_removes_only_invalid_and_expired_otps(): void
    {
        $otp = new OtpService();
        foreach (['active', 'invalid', 'expired'] as $identifier) {
            $otp->generate($identifier);
        }
        OtpModel::query()->where('identifier', 'invalid')->update(['valid' => false]);
        OtpModel::query()->where('identifier', 'expired')->update(['created_at' => Carbon::now()->subHour()]);

        $this->artisan('otp:clean')->assertExitCode(0);

        $this->assertSame(['active'], OtpModel::query()->pluck('identifier')->all());
    }
}
