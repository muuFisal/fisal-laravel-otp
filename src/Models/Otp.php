<?php

namespace Fisal\Otp\Models;

use Illuminate\Database\Eloquent\Model;

class Otp extends Model
{
    protected $table = 'otps';

    protected $fillable = [
        'identifier',
        'otp_type',
        'token',
        'validity',
        'attempts',
        'valid',
        'expires_at',
    ];

    protected $hidden = [
        'token',
    ];

    protected $casts = [
        'valid'    => 'boolean',
        'attempts' => 'integer',
        'validity' => 'integer',
        'expires_at' => 'datetime',
    ];
}
