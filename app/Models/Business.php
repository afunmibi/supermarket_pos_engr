<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'logo', 'address', 'phone', 'email',
        'currency', 'currency_symbol', 'tax_name', 'tax_rate',
        'tax_enabled', 'receipt_footer', 'invoice_prefix', 'receipt_prefix',
        'low_stock_threshold', 'allow_negative_stock', 'default_price_mode',
        'favicon',
    ];

    protected $casts = [
        'tax_rate' => 'decimal:2',
        'tax_enabled' => 'boolean',
        'allow_negative_stock' => 'boolean',
        'low_stock_threshold' => 'integer',
    ];

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function setting(string $key, $default = null)
    {
        $setting = $this->settings->firstWhere('key', $key);

        return $setting ? $setting->value : $default;
    }

    public function settings()
    {
        return $this->hasMany(Setting::class);
    }
}
