<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $table = 'platform_settings';
    protected $fillable = [
        'product_name', 'company_name', 'support_email', 'whatsapp_support_phone',
        'default_locale', 'default_currency', 'logo_path', 'favicon_path',
        'maintenance_mode', 'payment_methods', 'country_pricing', 'banner_path', 'primary_color', 'tagline', 'footer_text', 'vat_rate', 'bkash_merchant_number', 'bank_payment_instructions', 'country_vat_rates',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_mode' => 'boolean',
            'vat_rate' => 'decimal:2',
            'payment_methods' => 'array',
            'country_pricing' => 'array',
            'country_vat_rates' => 'array',
        ];
    }

    public function vatRateFor(?string $countryCode): float
    {
        $code = strtoupper(trim((string) $countryCode));
        $rates = $this->country_vat_rates ?? [];

        return array_key_exists($code, $rates)
            ? (float) $rates[$code]
            : (float) ($this->vat_rate ?? 0);
    }
}
