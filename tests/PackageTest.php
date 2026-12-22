<?php

namespace Fisal\Otp\Tests;

use Carbon\Carbon;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Otp as OtpService;
use Fisal\Otp\OtpServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_applications_can_still_mock_the_1_0_methods_with_plain_objects(): void
    {
        $this->mock(OtpService::class, function ($mock) {
            $mock->shouldReceive('generate')->andReturn((object) ['status' => false]);
            $mock->shouldReceive('validate')->andReturn((object) ['status' => true]);
        });

        $this->assertFalse(app(OtpService::class)->generate('user')->status);
        $this->assertTrue(app(OtpService::class)->validate('user', '1234')->status);
    }

    public function test_config_and_migrations_are_publishable(): void
    {
        $this->assertCount(1, ServiceProvider::pathsToPublish(OtpServiceProvider::class, 'otp-config'));
        $this->assertCount(1, ServiceProvider::pathsToPublish(OtpServiceProvider::class, 'otp-migrations'));
    }

    public function test_the_upgrade_migration_runs_on_a_1_0_table_with_duplicates_and_reverts(): void
    {
        $upgrade = require __DIR__ . '/../src/database/migrations/2026_12_22_000000_upgrade_otps_table.php';
        $upgrade->down();
        $this->assertFalse(Schema::hasColumn('otps', 'expires_at'));

        $row = ['identifier' => 'user', 'otp_type' => 'login', 'token' => '1234', 'validity' => 10];
        DB::table('otps')->insert([$row, $row]);
        $upgrade->up();

        $this->assertTrue(Schema::hasColumn('otps', 'expires_at'));
        $this->assertSame(0, DB::table('otps')->count());
        $this->assertTrue((new OtpService())->generate('user')->status);
    }

    public function test_translations_have_the_same_keys(): void
    {
        $keys = fn (string $locale) => array_keys(\Illuminate\Support\Arr::dot(require __DIR__ . "/../src/lang/{$locale}/otp.php"));

        $this->assertSame($keys('en'), $keys('ar'));
    }

    public function test_clean_command_removes_only_invalid_and_expired_otps(): void
    {
        $otp = new OtpService();
        foreach (['active', 'invalid', 'expired'] as $identifier) {
            $otp->generate($identifier);
        }
        OtpModel::query()->where('identifier', 'invalid')->update(['valid' => false]);
        OtpModel::query()->where('identifier', 'expired')->update(['expires_at' => Carbon::now()->subHour()]);

        $this->artisan('otp:clean')->assertExitCode(0);

        $this->assertSame(['active'], OtpModel::query()->pluck('identifier')->all());
    }
}
