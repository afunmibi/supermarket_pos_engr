<?php

namespace Database\Factories;

use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Business> */
class BusinessFactory extends Factory
{
    /**
     * Used by factory()->create() to instantiate the factory inside other factories.
     */
    public const HAS_FACTORY_CLASS = true;

    const ATTRIBUTES = [
        'name' => 'Felix Drinks & Beverages',
        'address' => '12 Allen Avenue, Ikeja, Lagos, Nigeria',
        'phone' => '+234 801 234 5678',
        'email' => 'info@felixdrinks.com',
        'currency' => 'NGN',
        'currency_symbol' => '₦',
        'tax_name' => 'VAT',
        'tax_enabled' => false,
        'tax_rate' => 0,
        'low_stock_threshold' => 10,
        'allow_negative_stock' => false,
        'default_price_mode' => 'selling',
        'receipt_footer' => 'Thank you for your patronage. Please drink responsibly.',
        'invoice_prefix' => 'INV-',
        'receipt_prefix' => 'RCT-',
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return self::ATTRIBUTES;
    }
}
