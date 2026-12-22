# Changelog

## 1.1.0 - Unreleased

### Upgrade notes

- Run `php artisan migrate`. The migration **deletes every stored OTP**, because the old plain-text codes can no longer be verified. Users have to request a new one.
- `APP_KEY` must be set, and the cache store used for attempts must be working (`OTP_CACHE_STORE`).
- `isValid()` now counts wrong tokens and can lock the OTP.
- The global `Otp` alias is now a facade. Code that did `new \Otp()` or type-hinted `\Otp` must use `Fisal\Otp\Otp`.
- `generate()` rejects lengths outside 4 to 64 and validity below 1 minute.
- Results are read-only `OtpResult` objects instead of `stdClass`. `status`, `message`, `token` and `remaining_attempts` read the same as before.
- Classes that extend `Fisal\Otp\Otp` must accept `string|BackedEnum $otpType`.
- Expiry is read from the new `expires_at` column, not from `created_at` plus `validity`.

### Security

- Store tokens as an HMAC keyed with the application key, and hide them from model serialization.
- Count wrong attempts in `isValid()`.
- Keep the attempts limit when the caller's transaction rolls back.
- Generate alphanumeric tokens with `random_int()`; repeated characters are possible and lengths above 36 are no longer cut short.
- Guarantee one OTP per identifier and type with a unique index and an atomic upsert.

### Added

- `Otp::for($identifier, $purpose)` with `send()`, `generate()`, `verify()`, `check()` and `throttle()`.
- Per-purpose settings, and backed enums as purposes.
- Send limits: cooldown, hourly, daily and a daily total for all clients.
- Delivery through Laravel notifications, with a localized mail.
- `OtpResult` with an `OtpFailure` reason, and Arabic and English translations.
- `ValidOtp` validation rule.
- `OtpSent`, `OtpVerified`, `OtpFailed` and `OtpLocked` events.
- `Otp::fake()` with assertions.
- Identifier normalizers, and support for codes typed with Arabic or Persian digits.
- `otp.cache_store` option, support for `app.previous_keys`, and the `otp-migrations` and `otp-translations` publish tags.
- Test suite and CI for Laravel 9 to 13, and for MySQL.

### Fixed

- Static usage from the README now works, through the new `Fisal\Otp\Facades\Otp` facade.
- An invalid argument no longer deletes the active OTP.
- `otp:clean` deletes with queries instead of loading every active OTP.
- The create migration is an anonymous class, so it cannot clash with one in the application.
- Redundant indexes on the `otps` table are gone.
