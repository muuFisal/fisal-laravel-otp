<?php

namespace Fisal\Otp;

use Carbon\Carbon;
use Fisal\Otp\Models\Otp as Model;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class Otp
{
    private const MIN_LENGTH = 4;

    private const MAX_LENGTH = 64;

    private const NUMERIC_CHARACTERS = '0123456789';

    /** Look-alike characters (0/o, 1/l/i) are left out on purpose. */
    private const ALPHANUMERIC_CHARACTERS = '23456789abcdefghjkmnpqrstuvwxyz';

    /**
     * Generate a new OTP and replace the active one for the same identifier and type.
     *
     * @param string $identifier  Anything you want to bind OTP to (phone/email/user_id/etc.)
     * @param string $tokenType   Token generation type: numeric|alpha_numeric
     * @param int    $length      OTP length (4 to 64)
     * @param int    $validity    Validity in minutes (at least 1)
     * @param string $otpType     Purpose/type: e.g. login|2fa|password_reset (bind validation to this type)
     *
     * @throws InvalidArgumentException When an argument is out of range or the token type is unknown.
     * @throws RuntimeException         When the application key is missing.
     */
    public function generate(
        string $identifier,
        string $tokenType = 'numeric',
        int $length = 4,
        int $validity = 10,
        string $otpType = 'default'
    ): object {
        if ($length < self::MIN_LENGTH || $length > self::MAX_LENGTH) {
            throw new InvalidArgumentException(
                sprintf('OTP length must be between %d and %d.', self::MIN_LENGTH, self::MAX_LENGTH)
            );
        }

        if ($validity < 1) {
            throw new InvalidArgumentException('OTP validity must be at least 1 minute.');
        }

        $token = $this->randomToken(match ($tokenType) {
            'numeric' => self::NUMERIC_CHARACTERS,
            'alpha_numeric' => self::ALPHANUMERIC_CHARACTERS,
            default => throw new InvalidArgumentException("{$tokenType} is not a supported token type"),
        }, $length);

        $hash = $this->hash($identifier, $otpType, $token, $this->keys()[0]);

        // Insert first, then drop the older ones: a failed insert keeps the previous OTP usable,
        // and no transaction is needed, which avoids gap-lock deadlocks on MySQL.
        $otp = Model::create([
            'identifier' => $identifier,
            'otp_type'   => $otpType,
            'token'      => $hash,
            'validity'   => $validity,
            'attempts'   => 0,
            'valid'      => true,
        ]);

        $this->active($identifier, $otpType)->where('id', '<', $otp->getKey())->delete();

        return (object) [
            'status'  => true,
            'token'   => $token,
            'message' => 'OTP generated',
        ];
    }

    /**
     * Boolean check that does NOT consume the OTP. Wrong tokens count towards the attempts limit.
     */
    public function isValid(string $identifier, string $token, string $otpType = 'default'): bool
    {
        return $this->check($identifier, $token, $otpType, false)->status;
    }

    /**
     * Validate an OTP with an expiry check, an attempts limit (config: otp.max_attempts)
     * and type binding. The OTP is consumed on success.
     */
    public function validate(string $identifier, string $token, string $otpType = 'default'): object
    {
        return $this->check($identifier, $token, $otpType, true);
    }

    private function check(string $identifier, string $token, string $otpType, bool $consume): object
    {
        $maxAttempts = max(1, (int) config('otp.max_attempts', 5));

        return DB::transaction(function () use ($identifier, $token, $otpType, $consume, $maxAttempts) {
            $otp = $this->active($identifier, $otpType)
                ->lockForUpdate()
                ->latest('id')
                ->first();

            if (! $otp) {
                return (object) [
                    'status'  => false,
                    'message' => 'OTP does not exist',
                ];
            }

            if ($this->isExpired($otp)) {
                $otp->update(['valid' => false]);

                return (object) [
                    'status'  => false,
                    'message' => 'OTP Expired',
                ];
            }

            $attempts = $this->attempts($otp);

            if ($attempts >= $maxAttempts || ! $this->matches($otp, $token)) {
                $attempts = min($maxAttempts, $attempts + 1);
                $this->recordAttempts($otp, $attempts, $maxAttempts);

                return (object) [
                    'status'             => false,
                    'message'            => 'OTP is not valid',
                    'remaining_attempts' => $maxAttempts - $attempts,
                ];
            }

            if ($consume) {
                $this->active($identifier, $otpType)->delete();
            }

            return (object) [
                'status'  => true,
                'message' => 'OTP is valid',
            ];
        });
    }

    private function active(string $identifier, string $otpType): Builder
    {
        return Model::query()
            ->where('identifier', $identifier)
            ->where('otp_type', $otpType)
            ->where('valid', true);
    }

    private function isExpired(Model $otp): bool
    {
        return Carbon::now()->greaterThan($this->expiresAt($otp));
    }

    private function expiresAt(Model $otp): Carbon
    {
        return Carbon::parse($otp->created_at)->addMinutes($otp->validity);
    }

    /**
     * The cache copy survives a rollback of the caller's transaction, and the database
     * copy survives a cache flush, so the highest of the two is the real count.
     */
    private function attempts(Model $otp): int
    {
        return max($otp->attempts, (int) $this->cache()->get($this->attemptsKey($otp), 0));
    }

    private function recordAttempts(Model $otp, int $attempts, int $maxAttempts): void
    {
        $this->cache()->put($this->attemptsKey($otp), $attempts, $this->expiresAt($otp)->addMinute());

        $otp->update([
            'attempts' => $attempts,
            'valid'    => $attempts < $maxAttempts,
        ]);
    }

    private function attemptsKey(Model $otp): string
    {
        return 'otp:attempts:' . hash('sha256', $otp->getKey() . '|' . $otp->token);
    }

    private function cache(): Repository
    {
        return Cache::store(config('otp.cache_store'));
    }

    /**
     * Hash against the stored identifier and type, not the caller's input, because
     * case-insensitive collations can match a row whose casing differs.
     */
    private function matches(Model $otp, string $token): bool
    {
        foreach ($this->keys() as $key) {
            if (hash_equals($otp->token, $this->hash($otp->identifier, $otp->otp_type, $token, $key))) {
                return true;
            }
        }

        return false;
    }

    private function hash(string $identifier, string $otpType, string $token, string $key): string
    {
        return hash_hmac('sha256', serialize([$identifier, $otpType, $token]), $key);
    }

    /**
     * The current application key first, then any previous keys kept for rotation.
     *
     * @return non-empty-list<string>
     */
    private function keys(): array
    {
        $current = (string) config('app.key');

        if ($current === '') {
            throw new RuntimeException('An application key is required to hash OTPs. Run "php artisan key:generate".');
        }

        return [$current, ...array_values(array_filter((array) config('app.previous_keys', [])))];
    }

    private function randomToken(string $characters, int $length): string
    {
        $token = '';
        $last = strlen($characters) - 1;

        for ($i = 0; $i < $length; $i++) {
            $token .= $characters[random_int(0, $last)];
        }

        return $token;
    }
}
