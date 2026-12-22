# fisal/laravel-otp

[![Tests](https://github.com/muuFisal/fisal-laravel-otp/actions/workflows/tests.yml/badge.svg)](https://github.com/muuFisal/fisal-laravel-otp/actions/workflows/tests.yml)
[![Latest version](https://img.shields.io/packagist/v/fisal/laravel-otp)](https://packagist.org/packages/fisal/laravel-otp)
[![Downloads](https://img.shields.io/packagist/dt/fisal/laravel-otp)](https://packagist.org/packages/fisal/laravel-otp)
[![License](https://img.shields.io/packagist/l/fisal/laravel-otp)](LICENSE)

One-time passwords for Laravel: generate, send, throttle and verify, with one active code per purpose.

- Codes are bound to an identifier and a purpose (`login`, `password_reset`, ...) and stored hashed.
- Wrong attempts are limited, and the limit survives transaction rollbacks.
- Sending is throttled per client, without letting a stranger lock an account out.
- Delivery uses Laravel notifications, so any channel works.
- Arabic and English messages, and codes typed with Arabic digits are accepted.
- `Otp::fake()` for your tests.

Supports PHP 8.1+ and Laravel 9 to 13.

## Installation

```bash
composer require fisal/laravel-otp:^2.0
php artisan migrate
```

Upgrading from 1.x? Follow the [upgrade guide](UPGRADE.md).

## What is new in 2.0

- `Otp::for()`: one fluent API to send, throttle and verify, with settings per purpose.
- Hashed codes, a safer attempts limit, and one active code per purpose guaranteed by the database.
- `ValidOtp` rule, events, failure reasons, Arabic and English messages, and `Otp::fake()`.

The full list is in the [changelog](CHANGELOG.md).

## Usage

```php
use Fisal\Otp\Facades\Otp;

// Generate a code and email it
Otp::for('user@example.com', 'login')->send();

// Verify it (consumed on success)
$result = Otp::for('user@example.com', 'login')->verify($request->code);

if (! $result->status) {
    return back()->withErrors(['code' => $result->reason->label()]);
}
```

The purpose can be a string or a backed enum.

| Method | What it does |
|---|---|
| `send($notifiable = null)` | Creates a code and sends it. The notifiable is optional when the identifier is an email. The result does not contain the code |
| `generate()` | Creates a code and returns it in `$result->token`, for when you deliver it yourself |
| `verify($code)` | Checks the code and consumes it on success |
| `check($code)` | Checks the code without consuming it. Wrong codes still count |
| `throttle()` | Counts a send before you look the account up, see below |

A failed result has a `reason` (`OtpFailure::NotFound`, `Expired`, `Invalid` or `Locked`) and, after a wrong code, `remaining_attempts`.

### Validation rule

```php
use Fisal\Otp\Rules\ValidOtp;

public function rules(): array
{
    return [
        'email' => ['required', 'email'],
        'code' => ['required', new ValidOtp((string) $this->email, 'login')],
    ];
}
```

The rule consumes the code, so do not call `verify()` after it. Keep it on the last field: the code is not consumed when an earlier field failed. Use `->withoutConsuming()` to only check it.

### Not revealing whether an account exists

```php
$otp = Otp::for($request->email, 'password_reset')->throttle(); // 429 for everyone alike

if ($user = User::firstWhere('email', $request->email)) {
    $otp->send($user);
}
```

## Configuration

```bash
php artisan vendor:publish --tag=otp-config
```

```php
'defaults' => ['type' => 'numeric', 'length' => 6, 'validity' => 10, /* ... */],

'purposes' => [
    'invitation' => ['validity' => 2880, 'max_attempts' => 3, 'throttle' => ['cooldown' => 300]],
],
```

Each purpose overrides only what it names. Default send limits: one per 60 seconds, 5 per hour and 10 per day for one client, and 30 per day for all clients together. When a limit is hit, `OtpThrottledException` becomes a 429 response with `Retry-After`. Limits use `request()->ip()`, so configure trusted proxies when you are behind one.

Other publish tags: `otp-migrations`, `otp-translations`.

### Your own message or channel

```php
use Fisal\Otp\Notifications\OtpNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

class SmsOtp extends OtpNotification implements ShouldQueue, ShouldBeEncrypted
{
    public function toSms($notifiable): string
    {
        return "Your code is {$this->token}";
    }
}
```

Set it as `notification`, with its `channels`, in `defaults` or for one purpose. The built-in notification is sent immediately. When you queue yours, keep `ShouldBeEncrypted`, because the payload contains the code.

### Phone numbers

By default identifiers are trimmed and emails lowercased. Set `normalizer` to `Fisal\Otp\Support\PhoneNormalizer::class` to also treat `+20 100 123 4567` and `00201001234567` as the same number. Do not use it when numeric identifiers can be something else, such as membership ids. You can also write your own `IdentifierNormalizer`.

## Events

`OtpSent`, `OtpVerified`, `OtpFailed` and `OtpLocked`, in `Fisal\Otp\Events`. They carry the identifier and the purpose, never the code.

## Testing your application

```php
Otp::fake('123456');

$this->post('/login', ['email' => 'user@example.com']);
Otp::assertSent('user@example.com', 'login');

$this->post('/login/verify', ['email' => 'user@example.com', 'code' => '123456'])->assertOk();
Otp::assertVerified('user@example.com', 'login');
```

The fake stores, sends and throttles nothing.

## Low-level API

The 1.0 methods still work. They take their own arguments and do **not** throttle or normalize, so do not mix them with `Otp::for()` for the same identifier.

```php
$token = Otp::generate(
    identifier: '201001234567',
    tokenType: 'numeric', // or alpha_numeric
    length: 6,            // 4 to 64
    validity: 5,          // minutes
    otpType: 'login'
)->token;

Otp::validate('201001234567', $token, 'login')->status; // consumes on success
Otp::isValid('201001234567', $token, 'login');          // does not
```

## Cleaning up

```php
// routes/console.php (Laravel 11+)
Schedule::command('otp:clean')->daily();
```

## Security notes

- Codes are stored as an HMAC keyed with `APP_KEY`. When you rotate the key, list the old one in `app.previous_keys`, or active codes stop working.
- Wrong attempts are counted in the database and in a cache store (`OTP_CACHE_STORE`), and the higher count wins. Use a persistent store that does not share the OTP database connection, such as `redis` or `file`. With `array`, or `database` on the same connection, a rollback of your own transaction can undo the count, so verify outside transactions.

Report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## Credits

Maintained by [Mohamed Fisal](https://mohamed-fisal.com). Version 1 was based on the OTP package by Michael Okoh.

## License

MIT, see [LICENSE](LICENSE).
