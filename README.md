# fisal/laravel-otp

A lightweight Laravel package to generate and validate one-time passwords (OTPs).

This is a maintained fork intended for real projects: it adds **OTP type binding** (e.g. `login`, `2fa`) and an **attempts limit**.

## Installation

```bash
composer require fisal/laravel-otp:^1.0
```

## Configuration (optional)

Publish config (optional):

```bash
php artisan vendor:publish --tag=otp-config
```

| Key | Env | Default | Purpose |
|---|---|---|---|
| `max_attempts` | `OTP_MAX_ATTEMPTS` | `5` | Failed attempts allowed before the OTP is locked |
| `cache_store` | `OTP_CACHE_STORE` | default store | Second copy of the attempts counter, see [Security notes](#security-notes) |

The migration runs automatically. To publish it instead:

```bash
php artisan vendor:publish --tag=otp-migrations
```

## Usage

### Generate OTP

```php
use Fisal\Otp\Facades\Otp;

// tokenType: numeric | alpha_numeric
// otpType: purpose binding (login | 2fa | reset_password | ...)
$result = Otp::generate(
    identifier: '201001234567',
    tokenType: 'numeric',
    length: 6,
    validity: 5,
    otpType: 'login'
);

$token = $result->token;
```

`length` must be 4 to 64 and `validity` at least 1 minute; anything else throws an `InvalidArgumentException`. Alphanumeric tokens leave out look-alike characters (`0/o`, `1/l/i`).

You can also inject the `Fisal\Otp\Otp` service instead of using the facade.

### Validate OTP (consumes on success)

```php
$result = Otp::validate(
    identifier: '201001234567',
    token: '123456',
    otpType: 'login'
);

if ($result->status) {
    // valid
} else {
    // invalid / expired
    // optional: $result->remaining_attempts
}
```

### Boolean check (does NOT consume)

```php
$isValid = Otp::isValid('201001234567', '123456', 'login');
```

A wrong token counts towards the same attempts limit as `validate()`.

## Security notes

- **Tokens are stored as an HMAC** keyed with `APP_KEY`. The plain token is only available in the result of `generate()`. When you rotate `APP_KEY`, list the old key in `app.previous_keys` (`APP_PREVIOUS_KEYS` on Laravel 11+) or active OTPs stop working.
- **The attempts counter is kept in the database and in the cache**, and the higher one wins. This keeps the limit working when your own transaction rolls back. Use a persistent store that does not share the OTP database connection, such as `redis` or `file`. The `array` store, or a `database` store on the same connection, does not give this protection; in that case call `validate()` outside your transactions.
- **Sending is not rate limited.** Every `generate()` starts a new attempts counter, so throttle the endpoint that sends OTPs.

## Artisan

Clean invalid and expired OTPs:

```bash
php artisan otp:clean
```

## License

MIT
