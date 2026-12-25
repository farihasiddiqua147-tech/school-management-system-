<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = ['name', 'code', 'monthly_price', 'currency', 'student_limit', 'features', 'country_prices', 'is_active'];

    protected function casts(): array
    {
        return ['monthly_price' => 'decimal:2', 'features' => 'array', 'country_prices' => 'array', 'is_active' => 'boolean'];
    }

    public function subscriptions(): HasMany { return $this->hasMany(Subscription::class); }

    public function priceFor(?string $countryCode): array
    {
        $country = strtoupper($countryCode ?: 'BD');
        $entry = $this->country_prices[$country] ?? null;
        if (is_array($entry) && isset($entry['monthly_price'], $entry['currency'])) {
            return ['monthly_price' => (float) $entry['monthly_price'], 'currency' => strtoupper((string) $entry['currency'])];
        }
        return ['monthly_price' => (float) $this->monthly_price, 'currency' => strtoupper((string) $this->currency)];
    }
}
