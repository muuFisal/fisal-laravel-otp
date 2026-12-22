<?php

namespace Fisal\Otp\Contracts;

interface IdentifierNormalizer
{
    /** Return one canonical form. Two different people must never end up with the same value. */
    public function normalize(string $identifier): string;
}
