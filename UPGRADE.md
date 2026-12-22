# Upgrade guide

## From 1.x to 2.0

Most applications only need steps 1 and 2. `generate()`, `validate()` and `isValid()` keep their arguments and messages.

### 1. Update the package

```bash
composer require fisal/laravel-otp:^2.0
```

### 2. Run the migration

```bash
php artisan migrate
```

The migration adds `expires_at` and a unique index, and **deletes every stored OTP**. Version 1 stored codes as plain text, and they can no longer be verified. Anyone holding an active code has to request a new one, so resend long-lived ones such as invitations.

Run it in the same deployment as the code: version 2 does not work on the old table.

### 3. Check the environment

- `APP_KEY` must be set, because codes are hashed with it.
- The cache store must work. Wrong attempts are also counted there, so that a rollback of your own transaction cannot reset the limit. A store that shares the OTP database connection does not give this protection; in that case pick another one with `OTP_CACHE_STORE`, or verify outside transactions.

### 4. Check your code

| If you | Then |
|---|---|
| Use `new \Otp()` or type-hint `\Otp` | Use `Fisal\Otp\Otp`. The global alias is now a facade |
| Call `isValid()` | Wrong tokens now count, and can lock the OTP |
| Use a length below 4 or above 64, or a validity below 1 minute | Change it; these throw an `InvalidArgumentException` |
| Read `token` from the `otps` table | You cannot: it is a hash. The code is only in the result of `generate()` |
| Change `created_at` to expire an OTP, for example in tests | Change `expires_at` |
| Write to the result object | It is read-only now |
| Extend `Fisal\Otp\Otp` | Accept `string\|BackedEnum $otpType` in the methods you override |

### 5. Optional: move to the new API

```php
// 1.x
$token = $otp->generate($email, 'numeric', 6, 10, 'login')->token;
$user->notify(new LoginCode($token));

// 2.0: settings from the config, send limits, and delivery included
Otp::for($email, 'login')->send($user);
```

Do not mix both styles for the same identifier: `Otp::for()` normalizes it and the older methods do not.
