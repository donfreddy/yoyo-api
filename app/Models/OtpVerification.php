<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Phone OTP challenge (code stored hashed). Used by the Twilio / custom SMS provider. */
class OtpVerification extends Model
{
    protected $fillable = ['country_code', 'phone', 'code', 'purpose', 'attempts', 'expires_at', 'verified_at', 'ip_address'];

    protected $hidden = ['code'];

    /** The code is hashed when set, so it is never stored readable; expires_at and verified_at read as dates. */
    protected function casts(): array
    {
        return [
            'code' => 'hashed',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    /** Whether the code's lifetime is over; verification then refuses it and a new code must be requested. */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
