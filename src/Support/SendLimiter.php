<?php

namespace Fisal\Otp\Support;

use Fisal\Otp\Exceptions\OtpThrottledException;
use Illuminate\Support\Facades\RateLimiter;

final class SendLimiter
{
    /**
     * Count one send and enforce the limits of a purpose.
     *
     * The cooldown, hourly and daily limits are per client network, so a stranger who knows an identifier cannot
     * lock its owner out. The last one caps all clients together, and is only reached by requests that passed their
     * own limits. Each check uses the count returned by its own atomic hit, so concurrent bursts cannot slip past.
     *
     * @throws OtpThrottledException
     */
    public static function hit(string $identifier, string $purpose, array $limits): void
    {
        $account = hash('sha256', serialize([$purpose, $identifier]));
        $client = $account . ':' . hash('sha256', self::clientNetwork());

        foreach ([
            ["otp:cooldown:{$client}", empty($limits['cooldown']) ? 0 : 1, (int) ($limits['cooldown'] ?? 0)],
            ["otp:hour:{$client}", (int) ($limits['per_hour'] ?? 0), 3600],
            ["otp:day:{$client}", (int) ($limits['per_day'] ?? 0), 86400],
            ["otp:day-all:{$account}", (int) ($limits['per_day_all_clients'] ?? 0), 86400],
        ] as [$key, $max, $seconds]) {
            if ($max > 0 && RateLimiter::hit($key, $seconds) > $max) {
                throw new OtpThrottledException(max(1, RateLimiter::availableIn($key)));
            }
        }
    }

    /** The full IPv4 address, or the /64 of an IPv6 one, because a single client can rotate through its whole /64. */
    private static function clientNetwork(): string
    {
        $ip = (string) request()->ip();
        $packed = @inet_pton($ip);

        if ($packed === false || strlen($packed) !== 16 || str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return $ip;
        }

        return bin2hex(substr($packed, 0, 8));
    }
}
