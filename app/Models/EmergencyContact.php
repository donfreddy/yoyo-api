<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyContact extends Model
{
    protected $fillable = ['user_id', 'name', 'country_code', 'phone', 'relationship', 'auto_share_trips'];

    /** Mirrors the column default so a freshly created contact serialises it too. */
    protected $attributes = ['auto_share_trips' => false];

    /** auto_share_trips reads as a boolean: when on, the contact gets the live trip link by SMS as each trip starts. */
    protected function casts(): array
    {
        return ['auto_share_trips' => 'boolean'];
    }

    /** The user who added this trusted contact; the contact is texted when that user raises an SOS. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
