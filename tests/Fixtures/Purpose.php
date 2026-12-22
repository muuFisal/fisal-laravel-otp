<?php

namespace Fisal\Otp\Tests\Fixtures;

enum Purpose: string
{
    case Login = 'login';
    case Invitation = 'invitation';
}
