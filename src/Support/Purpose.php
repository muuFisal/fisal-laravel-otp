<?php

namespace Fisal\Otp\Support;

use BackedEnum;
use Fisal\Otp\Notifications\OtpNotification;

final class Purpose
{
    private const DEFAULTS = [
        'type' => 'numeric',
        'length' => 6,
        'validity' => 10,
        'channels' => ['mail'],
        'notification' => OtpNotification::class,
        'throttle' => [
            'cooldown' => 60,
            'per_hour' => 5,
            'per_day' => 10,
            'per_day_all_clients' => 30,
        ],
    ];

    public static function name(string|BackedEnum $purpose): string
    {
        return $purpose instanceof BackedEnum ? (string) $purpose->value : $purpose;
    }

    /** Package defaults, then otp.defaults, then otp.purposes.{name}. */
    public static function settings(string $name): array
    {
        $settings = self::DEFAULTS;

        // Not dot notation: a purpose name may contain dots.
        foreach ([config('otp.defaults', []), config('otp.purposes', [])[$name] ?? []] as $overrides) {
            $inherited = $settings['throttle'];
            $throttle = $overrides['throttle'] ?? [];
            $settings = array_merge($settings, $overrides);
            // false turns throttling off; a partial list only changes the limits it names.
            $settings['throttle'] = $throttle === false ? [] : array_merge($inherited, $throttle);
        }

        return $settings;
    }

    public static function maxAttempts(string $name): int
    {
        return max(1, (int) (config('otp.purposes', [])[$name]['max_attempts'] ?? config('otp.max_attempts', 5)));
    }
}
