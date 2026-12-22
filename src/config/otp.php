<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Max attempts
    |--------------------------------------------------------------------------
    | Maximum number of failed attempts allowed before OTP becomes invalid.
    */
    'max_attempts' => env('OTP_MAX_ATTEMPTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Attempts cache store
    |--------------------------------------------------------------------------
    | Failed attempts are also counted in this cache store, so a rollback of your
    | own transaction cannot reset them. Null uses the default store. Pick a
    | persistent one that does not share the OTP database connection, such as
    | redis or file. The "array" store and a "database" store on the same
    | connection do not protect against rollbacks.
    */
    'cache_store' => env('OTP_CACHE_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Otp::for() defaults
    |--------------------------------------------------------------------------
    | Used by Otp::for(). The low-level generate() takes its own arguments and
    | is not throttled. Throttle limits count sends; 0 disables one limit and
    | 'throttle' => false disables them all. The first three are per client
    | network, the last one covers all clients together.
    */
    'defaults' => [
        'type' => 'numeric', // numeric | alpha_numeric
        'length' => 6,
        'validity' => 10, // minutes
        'channels' => ['mail'],
        'notification' => \Fisal\Otp\Notifications\OtpNotification::class,
        'throttle' => [
            'cooldown' => 60, // seconds between two sends
            'per_hour' => 5,
            'per_day' => 10,
            'per_day_all_clients' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Purposes
    |--------------------------------------------------------------------------
    | Override any default for one purpose. 'max_attempts' is also accepted here.
    */
    'purposes' => [
        // 'invitation' => ['validity' => 2880, 'max_attempts' => 3],
    ],

    /*
    |--------------------------------------------------------------------------
    | Identifier normalizer
    |--------------------------------------------------------------------------
    | A class implementing Fisal\Otp\Contracts\IdentifierNormalizer, used by
    | Otp::for(). The default trims and lowercases emails. PhoneNormalizer also
    | unifies phone formats; read its notes before using it.
    */
    'normalizer' => \Fisal\Otp\Support\DefaultNormalizer::class,

];
