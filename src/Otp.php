<?php

namespace Fisal\Otp;

use BackedEnum;
use Carbon\Carbon;
use Fisal\Otp\Contracts\IdentifierNormalizer;
use Fisal\Otp\Events\OtpFailed;
use Fisal\Otp\Events\OtpLocked;
use Fisal\Otp\Events\OtpVerified;
use Fisal\Otp\Models\Otp as Model;
use Fisal\Otp\Support\DefaultNormalizer;
use Fisal\Otp\Support\Purpose;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
     * Start here in new code: applies the purpose settings, normalization and send limits from config/otp.php.
     */
    public function for(string $identifier, string|BackedEnum $purpose = 'default'): PendingOtp
    {
        return $this->pending($this->normalize($identifier), Purpose::name($purpose));
    }

    /**
     * Low-level: generate a new OTP and replace the active one for the same identifier and type.
     *
     * @param string $identifier  Anything you want to bind OTP to (phone/email/user_id/etc.)
     * @param string $tokenType   Token generation type: numeric|alpha_numeric
     * @param int    $length      OTP length (4 to 64)
     * @param int    $validity    Validity in minutes (at least 1)
     * @param string|BackedEnum $otpType  Purpose/type: e.g. login|2fa|password_reset (bind validation to this type)
     *
     * @return OtpResult Declared as object, like in 1.0, so existing mocks and subclasses keep working.
     *
     * @throws InvalidArgumentException When an argument is out of range or the token type is unknown.
     * @throws RuntimeException         When the application key is missing.
     */
    public function generate(
        string $identifier,
        string $tokenType = 'numeric',
        int $length = 4,
        int $validity = 10,
        string|BackedEnum $otpType = 'default'
    ): object {
        $otpType = Purpose::name($otpType);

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

        $now = Carbon::now();

        // One row per identifier and type: the upsert replaces it atomically, also under concurrent requests.
        DB::transaction(fn () => Model::query()->upsert([[
            'identifier' => $identifier,
            'otp_type'   => $otpType,
            'token'      => $hash,
            'validity'   => $validity,
            'attempts'   => 0,
            'valid'      => true,
            'expires_at' => $now->copy()->addMinutes($validity),
            'created_at' => $now,
        ]], ['identifier', 'otp_type'], [
            'identifier', 'otp_type', 'token', 'validity', 'attempts', 'valid', 'expires_at', 'created_at',
        ]), 3);

        // The same code can come up twice in a row; it must not inherit the old counter.
        $this->cache()->forget($this->attemptsKey($hash));

        return new OtpResult(true, 'OTP generated', $token);
    }

    /**
     * Boolean check that does NOT consume the OTP. Wrong tokens count towards the attempts limit.
     */
    public function isValid(string $identifier, string $token, string|BackedEnum $otpType = 'default'): bool
    {
        return $this->check($identifier, $token, $otpType)->status;
    }

    /**
     * Validate an OTP with an expiry check, an attempts limit (config: otp.max_attempts)
     * and type binding. The OTP is consumed on success.
     *
     * @return OtpResult Declared as object, like in 1.0, so existing mocks and subclasses keep working.
     */
    public function validate(string $identifier, string $token, string|BackedEnum $otpType = 'default'): object
    {
        return $this->attempt($identifier, $token, Purpose::name($otpType), true);
    }

    /**
     * Same as validate(), but the OTP is not consumed. Wrong tokens count towards the attempts limit.
     */
    public function check(string $identifier, string $token, string|BackedEnum $otpType = 'default'): OtpResult
    {
        return $this->attempt($identifier, $token, Purpose::name($otpType), false);
    }

    protected function pending(string $identifier, string $purpose): PendingOtp
    {
        return new PendingOtp($this, $identifier, $purpose);
    }

    protected function normalize(string $identifier): string
    {
        /** @var IdentifierNormalizer $normalizer */
        $normalizer = app(config('otp.normalizer') ?? DefaultNormalizer::class);

        return $normalizer->normalize($identifier);
    }

    private function attempt(string $identifier, string $token, string $otpType, bool $consume): OtpResult
    {
        $result = DB::transaction(
            fn () => $this->attemptLocked($identifier, $token, $otpType, $consume)
        );

        if ($result->reason) {
            Event::dispatch(new OtpFailed($identifier, $otpType, $result->reason));

            if ($result->remaining_attempts === 0) {
                Event::dispatch(new OtpLocked($identifier, $otpType));
            }
        } elseif ($consume) {
            Event::dispatch(new OtpVerified($identifier, $otpType));
        }

        return $result;
    }

    private function attemptLocked(string $identifier, string $token, string $otpType, bool $consume): OtpResult
    {
        $maxAttempts = Purpose::maxAttempts($otpType);

        $otp = Model::query()
            ->where('identifier', $identifier)
            ->where('otp_type', $otpType)
            ->lockForUpdate()
            ->first();

        if (! $otp?->valid) {
            return new OtpResult(false, 'OTP does not exist', reason: match (true) {
                $otp === null => OtpFailure::NotFound,
                $otp->attempts >= $maxAttempts => OtpFailure::Locked,
                default => OtpFailure::Expired,
            });
        }

        if (! $otp->expires_at || $otp->expires_at->isPast()) {
            $otp->update(['valid' => false]);

            return new OtpResult(false, 'OTP Expired', reason: OtpFailure::Expired);
        }

        $attempts = $this->attempts($otp);

        if ($attempts >= $maxAttempts || ! $this->matches($otp, $token)) {
            $attempts = min($maxAttempts, $attempts + 1);
            $this->recordAttempts($otp, $attempts, $maxAttempts);

            return new OtpResult(
                false,
                'OTP is not valid',
                reason: $attempts >= $maxAttempts ? OtpFailure::Locked : OtpFailure::Invalid,
                remaining_attempts: $maxAttempts - $attempts
            );
        }

        if ($consume) {
            $otp->delete();
        }

        return new OtpResult(true, 'OTP is valid');
    }

    /**
     * The cache copy survives a rollback of the caller's transaction, and the database
     * copy survives a cache flush, so the highest of the two is the real count.
     */
    private function attempts(Model $otp): int
    {
        return max($otp->attempts, (int) $this->cache()->get($this->attemptsKey($otp->token), 0));
    }

    private function recordAttempts(Model $otp, int $attempts, int $maxAttempts): void
    {
        $this->cache()->put($this->attemptsKey($otp->token), $attempts, $otp->expires_at->copy()->addMinute());

        $otp->update([
            'attempts' => $attempts,
            'valid'    => $attempts < $maxAttempts,
        ]);
    }

    /** The stored hash already binds the identifier, the type and the code. */
    private function attemptsKey(string $hash): string
    {
        return 'otp:attempts:' . hash('sha256', $hash);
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

    protected function randomToken(string $characters, int $length): string
    {
        $token = '';
        $last = strlen($characters) - 1;

        for ($i = 0; $i < $length; $i++) {
            $token .= $characters[random_int(0, $last)];
        }

        return $token;
    }
}
