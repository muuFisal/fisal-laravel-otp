# Changelog

## 1.1.0 - Unreleased

### Upgrade notes

- OTPs that are active during the upgrade stop working, because tokens are now stored hashed. Users have to request a new one.
- `APP_KEY` must be set.
- `isValid()` now counts wrong tokens and can lock the OTP.
- The global `Otp` alias is now a facade. Code that did `new \Otp()` or type-hinted `\Otp` must use `Fisal\Otp\Otp`.
- The cache store used for attempts must be working. Set `OTP_CACHE_STORE` if the default one is not suitable.
- `generate()` rejects lengths outside 4 to 64 and validity below 1 minute.

### Security

- Store tokens as an HMAC keyed with the application key, and hide them from model serialization.
- Count wrong attempts in `isValid()`.
- Keep the attempts limit when the caller's transaction rolls back.
- Generate alphanumeric tokens with `random_int()`; repeated characters are possible and lengths above 36 are no longer cut short.
- Consume every active OTP of the same identifier and type on success.

### Fixed

- Static usage from the README now works, through the new `Fisal\Otp\Facades\Otp` facade.
- An invalid argument or a failed insert no longer deletes the active OTP.
- The migration is an anonymous class, so it cannot clash with a `CreateOtpsTable` class in the application.

### Added

- `otp-migrations` publish tag and `otp.cache_store` option.
- Support for `app.previous_keys`.
- Test suite and CI for Laravel 9 to 13.
