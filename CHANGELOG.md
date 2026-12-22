# Changelog

This project follows [Semantic Versioning](https://semver.org).

## [2.0.0] - 2026-12-22

A security and usability release. See [UPGRADE.md](UPGRADE.md) before updating from 1.x.

### Breaking changes

- A new migration is required, and it deletes every stored OTP.
- `APP_KEY` and a working cache store are required.
- The global `Otp` alias is a facade instead of the service class.
- `isValid()` counts wrong tokens and can lock the OTP.
- `generate()` rejects lengths outside 4 to 64 and validity below 1 minute.
- Results are read-only `OtpResult` objects instead of `stdClass`.
- Classes that extend `Fisal\Otp\Otp` must accept `string|BackedEnum $otpType`.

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

## [1.0.3] - 2026-02-13

- Allow Laravel 12 and 13, and newer PHP versions.

## [1.0.2] - 2026-02-13

- Improve the Composer metadata: description, keywords, homepage and support links.
- Allow PHPUnit 11 for development.

## [1.0.1] - 2026-02-13

- Update the license and add the maintainer information.

## [1.0.0] - 2026-02-13

- First release, based on the OTP package by Michael Okoh.
- Bind OTPs to a type, such as `login` or `2fa`.
- Limit wrong attempts.

[2.0.0]: https://github.com/muuFisal/fisal-laravel-otp/compare/v1.0.3...v2.0.0
[1.0.3]: https://github.com/muuFisal/fisal-laravel-otp/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/muuFisal/fisal-laravel-otp/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/muuFisal/fisal-laravel-otp/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/muuFisal/fisal-laravel-otp/releases/tag/v1.0.0
