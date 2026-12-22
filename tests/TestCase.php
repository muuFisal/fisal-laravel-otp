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

        // SQLite in memory by default. Set OTP_TEST_MYSQL_DATABASE to run the suite on MySQL.
        if ($database = getenv('OTP_TEST_MYSQL_DATABASE')) {
            $app['config']->set('database.default', 'mysql');
            $app['config']->set('database.connections.mysql', array_merge($app['config']->get('database.connections.mysql'), [
                'host' => getenv('OTP_TEST_MYSQL_HOST') ?: '127.0.0.1',
                'port' => getenv('OTP_TEST_MYSQL_PORT') ?: '3306',
                'database' => $database,
                'username' => getenv('OTP_TEST_MYSQL_USERNAME') ?: 'root',
                'password' => getenv('OTP_TEST_MYSQL_PASSWORD') ?: '',
            ]));
        }
    }

    /**
     * A token of the same length that is guaranteed to differ from the given one.
     */
    protected function wrongToken(string $token): string
    {
        return ($token[0] === '2' ? '3' : '2') . substr($token, 1);
    }
}
