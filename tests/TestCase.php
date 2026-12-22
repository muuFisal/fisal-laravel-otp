<?php

namespace Fisal\Otp\Tests;

use Fisal\Otp\OtpServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [
            OtpServiceProvider::class,
        ];
    }

    /**
     * Read the aliases from composer.json, so the tests exercise what package discovery registers.
     */
    protected function getPackageAliases($app)
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true);

        return $composer['extra']['laravel']['aliases'];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('cache.default', 'array');
        $app['config']->set('database.default', 'testing');
    }

    /**
     * A token of the same length that is guaranteed to differ from the given one.
     */
    protected function wrongToken(string $token): string
    {
        return ($token[0] === '2' ? '3' : '2') . substr($token, 1);
    }
}
