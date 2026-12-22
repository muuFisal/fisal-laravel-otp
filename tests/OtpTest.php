<?php

namespace Fisal\Otp\Tests;

use Carbon\Carbon;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Otp;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class OtpTest extends TestCase
{
    public function test_generate_creates_one_valid_otp_per_identifier_and_type(): void
    {
        $otp = new Otp();

        $otp->generate('user-1', 'numeric', 4, 10, 'login');
        $otp->generate('user-1', 'numeric', 4, 10, 'login');

        $this->assertSame(1, OtpModel::query()->where('identifier', 'user-1')->where('otp_type', 'login')->count());
        $this->assertTrue(OtpModel::query()->first()->valid);
    }

    public function test_validate_consumes_on_success(): void
    {
        $otp = new Otp();
        $token = $otp->generate('user-2', 'numeric', 4, 10, '2fa')->token;

        $this->assertTrue($otp->validate('user-2', $token, '2fa')->status);
        $this->assertSame(0, OtpModel::query()->count());
        $this->assertFalse($otp->validate('user-2', $token, '2fa')->status);
    }

    public function test_validate_respects_attempts_limit(): void
    {
        config()->set('otp.max_attempts', 2);

        $otp = new Otp();
        $token = $otp->generate('user-3', 'numeric', 4, 10, 'login')->token;
        $wrong = $this->wrongToken($token);

        $first = $otp->validate('user-3', $wrong, 'login');
        $this->assertFalse($first->status);
        $this->assertSame(1, $first->remaining_attempts);
        $this->assertSame(1, OtpModel::query()->first()->attempts);

        $second = $otp->validate('user-3', $wrong, 'login');
        $this->assertSame(0, $second->remaining_attempts);
        $this->assertFalse(OtpModel::query()->first()->valid);

        $this->assertFalse($otp->validate('user-3', $token, 'login')->status);
    }

    public function test_validate_fails_when_expired(): void
    {
        $otp = new Otp();
        $token = $otp->generate('user-4', 'numeric', 4, 1, 'login')->token;
        $this->expire(OtpModel::query()->first());

        $result = $otp->validate('user-4', $token, 'login');

        $this->assertFalse($result->status);
        $this->assertSame('OTP Expired', $result->message);
    }

    public function test_otp_is_bound_to_its_type_and_identifier(): void
    {
        $otp = new Otp();
        $token = $otp->generate('user', 'numeric', 6, 10, 'login')->token;

        $this->assertFalse($otp->validate('user', $token, '2fa')->status);
        $this->assertFalse($otp->validate('other', $token, 'login')->status);
        $this->assertTrue($otp->validate('user', $token, 'login')->status);
    }

    public function test_token_is_stored_hashed_and_hidden(): void
    {
        $token = (new Otp())->generate('user', 'numeric', 6)->token;
        $row = OtpModel::query()->first();

        $this->assertNotSame($token, $row->token);
        $this->assertSame(64, strlen($row->token));
        $this->assertNotSame(hash('sha256', $token), $row->token);
        $this->assertArrayNotHasKey('token', $row->toArray());
    }

    public function test_a_stored_hash_cannot_be_used_as_a_token_or_moved_to_another_identifier(): void
    {
        $otp = new Otp();
        $token = $otp->generate('attacker', 'numeric', 6)->token;
        $hash = OtpModel::query()->first()->token;
        $otp->generate('victim', 'numeric', 6);
        OtpModel::query()->where('identifier', 'victim')->update(['token' => $hash]);

        $this->assertFalse($otp->validate('attacker', $hash)->status);
        $this->assertFalse($otp->validate('victim', $token)->status);
    }

    public function test_active_otps_survive_app_key_rotation_through_previous_keys(): void
    {
        $otp = new Otp();
        $oldKey = config('app.key');
        $token = $otp->generate('user')->token;

        config()->set('app.key', 'base64:' . base64_encode(str_repeat('n', 32)));
        $this->assertFalse($otp->isValid('user', $token));

        config()->set('app.previous_keys', [$oldKey]);
        $this->assertTrue($otp->isValid('user', $token));
    }

    public function test_generate_requires_an_app_key(): void
    {
        config()->set('app.key', null);

        $this->expectException(RuntimeException::class);
        (new Otp())->generate('user');
    }

    public function test_lookup_keeps_working_on_case_insensitive_collations(): void
    {
        DB::statement('DROP TABLE otps');
        DB::statement('CREATE TABLE otps (id INTEGER PRIMARY KEY, identifier VARCHAR COLLATE NOCASE, otp_type VARCHAR, token VARCHAR, validity INTEGER, attempts INTEGER, valid INTEGER, created_at DATETIME, updated_at DATETIME)');

        $otp = new Otp();
        $token = $otp->generate('User@Example.com')->token;

        $this->assertTrue($otp->validate('user@example.com', $token)->status);
    }

    public function test_is_valid_does_not_consume(): void
    {
        $otp = new Otp();
        $token = $otp->generate('user')->token;

        $this->assertTrue($otp->isValid('user', $token));
        $this->assertTrue($otp->isValid('user', $token));
        $this->assertSame(0, OtpModel::query()->first()->attempts);
        $this->assertTrue($otp->validate('user', $token)->status);
    }

    public function test_is_valid_fails_when_missing_or_expired(): void
    {
        $otp = new Otp();
        $this->assertFalse($otp->isValid('user', '1234'));

        $token = $otp->generate('user')->token;
        $this->expire(OtpModel::query()->first());

        $this->assertFalse($otp->isValid('user', $token));
        $this->assertFalse(OtpModel::query()->first()->valid);
    }

    public function test_is_valid_and_validate_share_one_attempts_limit(): void
    {
        config()->set('otp.max_attempts', 3);
        $otp = new Otp();
        $token = $otp->generate('user')->token;
        $wrong = $this->wrongToken($token);

        $otp->isValid('user', $wrong);
        $otp->validate('user', $wrong);
        $otp->isValid('user', $wrong);

        $this->assertFalse($otp->isValid('user', $token));
        $this->assertFalse($otp->validate('user', $token)->status);
    }

    public function test_attempts_survive_an_outer_transaction_rollback(): void
    {
        config()->set('otp.max_attempts', 3);
        $otp = new Otp();
        $token = $otp->generate('user')->token;
        $wrong = $this->wrongToken($token);

        foreach ([2, 1, 0] as $remaining) {
            $this->assertSame($remaining, $this->validateAndRollBack($otp, 'user', $wrong)->remaining_attempts);
        }

        $this->assertSame(0, OtpModel::query()->first()->attempts);
        $result = $otp->validate('user', $token);
        $this->assertFalse($result->status);
        $this->assertSame(0, $result->remaining_attempts);
        $this->assertFalse(OtpModel::query()->first()->valid);
    }

    public function test_flushing_the_cache_does_not_reset_attempts(): void
    {
        config()->set('otp.max_attempts', 2);
        $otp = new Otp();
        $token = $otp->generate('user')->token;
        $wrong = $this->wrongToken($token);

        $otp->validate('user', $wrong);
        cache()->flush();
        $this->assertSame(0, $otp->validate('user', $wrong)->remaining_attempts);

        $this->assertFalse($otp->validate('user', $token)->status);
    }

    public function test_attempts_counter_uses_the_configured_cache_store(): void
    {
        config()->set('cache.stores.otp', ['driver' => 'array']);
        config()->set('otp.cache_store', 'otp');
        config()->set('otp.max_attempts', 1);
        $otp = new Otp();
        $token = $otp->generate('user')->token;

        $this->validateAndRollBack($otp, 'user', $this->wrongToken($token));
        cache()->store('array')->flush();
        $this->assertFalse($otp->isValid('user', $token));
    }

    public function test_a_new_otp_starts_with_a_fresh_counter(): void
    {
        config()->set('otp.max_attempts', 1);
        $otp = new Otp();
        $otp->validate('user', $this->wrongToken($otp->generate('user')->token));

        $this->assertTrue($otp->validate('user', $otp->generate('user')->token)->status);
    }

    public function test_success_consumes_every_active_otp_of_the_same_purpose(): void
    {
        $otp = new Otp();
        $old = $otp->generate('user')->token;
        $duplicate = OtpModel::query()->first()->getAttributes();
        $new = $otp->generate('user')->token;
        $otp->generate('user', otpType: 'login');
        // Simulate the older row surviving a concurrent generate().
        DB::table('otps')->insert($duplicate);

        $this->assertTrue($otp->validate('user', $new)->status);
        $this->assertFalse($otp->validate('user', $old)->status);
        $this->assertSame(['login'], OtpModel::query()->pluck('otp_type')->all());
    }

    public function test_a_failed_insert_keeps_the_previous_otp(): void
    {
        $otp = new Otp();
        $token = $otp->generate('user')->token;
        OtpModel::creating(fn () => throw new RuntimeException('insert failed'));

        try {
            $otp->generate('user');
            $this->fail('Expected the insert to fail.');
        } catch (RuntimeException $e) {
            $this->assertSame('insert failed', $e->getMessage());
        } finally {
            OtpModel::flushEventListeners();
        }

        $this->assertTrue($otp->validate('user', $token)->status);
    }

    public function test_numeric_tokens_have_the_requested_shape(): void
    {
        $this->assertMatchesRegularExpression('/^[0-9]{8}$/', (new Otp())->generate('user', 'numeric', 8)->token);
    }

    public function test_alphanumeric_tokens_are_not_seedable_and_allow_repeats(): void
    {
        $otp = new Otp();
        mt_srand(1);
        $first = $otp->generate('user', 'alpha_numeric', 64)->token;
        mt_srand(1);
        $second = $otp->generate('user', 'alpha_numeric', 64)->token;

        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/^[2-9a-hjkmnp-z]{64}$/', $first);
        $this->assertTrue($otp->validate('user', $second)->status);
    }

    /**
     * @dataProvider invalidArguments
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidArguments')]
    public function test_invalid_arguments_are_rejected_and_keep_the_active_otp(string $type, int $length, int $validity): void
    {
        $otp = new Otp();
        $token = $otp->generate('user')->token;

        try {
            $otp->generate('user', $type, $length, $validity);
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertTrue($otp->validate('user', $token)->status);
        }
    }

    public static function invalidArguments(): array
    {
        return [
            'unknown type' => ['bad', 4, 10],
            'zero length' => ['numeric', 0, 10],
            'negative length' => ['numeric', -1, 10],
            'too short' => ['numeric', 3, 10],
            'too long' => ['alpha_numeric', 65, 10],
            'zero validity' => ['numeric', 4, 0],
            'negative validity' => ['numeric', 4, -5],
        ];
    }

    private function expire(OtpModel $row): void
    {
        $row->created_at = Carbon::now()->subMinutes($row->validity + 5);
        $row->save();
    }

    private function validateAndRollBack(Otp $otp, string $identifier, string $token): object
    {
        DB::beginTransaction();

        try {
            return $otp->validate($identifier, $token);
        } finally {
            DB::rollBack();
        }
    }
}
