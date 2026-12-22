<?php

namespace Fisal\Otp\Support;

/**
 * Also reduces international phone numbers to their digits, so "+20 100 123 4567" and "00201001234567" match.
 *
 * Opt in only when numeric identifiers are phone numbers: ids such as "00123456" and "123456" become equal.
 * It does not guess a country code, so local numbers must be converted before they get here.
 */
class PhoneNormalizer extends DefaultNormalizer
{
    public function normalize(string $identifier): string
    {
        $identifier = parent::normalize($identifier);
        $phone = Digits::toAscii($identifier);

        if (! preg_match('/^\+?[\d\s().-]{7,}$/', $phone)) {
            return $identifier;
        }

        return (string) preg_replace('/^00/', '', (string) preg_replace('/\D/', '', $phone));
    }
}
