<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $table = 'platform_settings';
    protected $fillable = [
        'product_name', 'company_name', 'support_email', 'whatsapp_support_phone',
        'default_locale', 'default_currency', 'logo_path', 'favicon_path',
        'maintenance_mode', 'payment_methods', 'country_pricing', 'banner_path', 'primary_color', 'tagline', 'footer_text',
    ];

    protected function casts(): array
    {
        return [
            'maintenance_mode' => 'boolean',
            'payment_methods' => 'array',
            'country_pricing' => 'array',
        ];
    }
}
