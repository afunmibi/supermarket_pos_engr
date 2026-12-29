<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'branch_id', 'customer_id', 'user_id',
        'invoice_number', 'receipt_number', 'sale_date',
        'subtotal', 'discount', 'tax', 'total', 'amount_paid', 'balance',
        'cost_of_goods', 'gross_profit', 'status', 'payment_status', 'sale_type',
        'debtor_name', 'debtor_phone', 'credit_reason', 'promised_payment_date',
        'cashier_name', 'notes',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'balance' => 'decimal:2',
        'promised_payment_date' => 'date',
        'cost_of_goods' => 'decimal:2',
        'gross_profit' => 'decimal:2',
        'sale_date' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function returns()
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function warranties()
    {
        return $this->hasMany(Warranty::class);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isCredit(): bool
    {
        return $this->payment_status === 'credit' || $this->payment_status === 'partial';
    }

    /**
     * A sale still carrying an unsettled balance.
     */
    public function hasOutstandingBalance(): bool
    {
        return $this->isCredit() && (float) $this->balance > 0;
    }
}
