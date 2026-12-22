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

];
