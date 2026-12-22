<?php

return [
    'failures' => [
        'not_found' => 'The code is incorrect.',
        'invalid' => 'The code is incorrect.',
        'expired' => 'The code has expired. Request a new one.',
        'locked' => 'Too many wrong attempts. Request a new code.',
    ],
    'throttled' => 'Please wait :seconds seconds before requesting another code.',
    'mail' => [
        'subject' => 'Your verification code',
        'code' => 'Your verification code is: :code',
        'expiry' => 'The code is valid for :minutes minutes. Do not share it with anyone.',
        'ignore' => 'If you did not request this code, you can ignore this message.',
    ],
];
