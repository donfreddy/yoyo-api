<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    protected $fillable = ['name', 'iso2', 'iso3', 'phone_code', 'currency_code', 'currency_symbol', 'timezone', 'flag', 'is_active'];

    /** is_active reads as a boolean. */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** The cities in this country. */
    public function cities(): HasMany
    {
        return $this->hasMany(City::class);
    }
}
