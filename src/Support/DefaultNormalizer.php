<?php

namespace Fisal\Otp\Support;

use Fisal\Otp\Contracts\IdentifierNormalizer;

/** Trims every identifier and lowercases emails. Anything else is left as it is. */
class DefaultNormalizer implements IdentifierNormalizer
{
    public function normalize(string $identifier): string
    {
        $identifier = trim($identifier);

        return str_contains($identifier, '@') ? mb_strtolower($identifier) : $identifier;
    }
}
