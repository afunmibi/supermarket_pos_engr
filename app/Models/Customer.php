<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'branch_id', 'name', 'phone', 'email', 'address',
        'type', 'opening_balance', 'notes', 'status',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function payments()
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /**
     * Every payment that has been applied to one of this customer's sales.
     */
    public function salePayments()
    {
        return $this->hasManyThrough(SalePayment::class, Sale::class);
    }

    public function totalPurchases()
    {
        return $this->sales()->whereIn('status', ['completed', 'returned'])->sum('total');
    }

    public function totalPaid()
    {
        return $this->payments()->sum('amount');
    }

    /**
     * What the customer still owes.
     *
     * A sale's `balance` is already reduced whenever a payment is applied to
     * it, so only the part of a customer payment that was not applied to a
     * sale may be subtracted. Subtracting every payment as well would count
     * each part payment twice and make a debtor look settled too early.
     */
    public function outstandingBalance(): float
    {
        $creditSales = $this->sales()
            ->where('status', 'completed')
            ->whereIn('payment_status', ['credit', 'partial'])
            ->where('balance', '>', 0)
            ->sum('balance');

        $unappliedPayments = max(
            0,
            (float) $this->totalPaid()
                - (float) $this->salePayments()->whereNotNull('customer_payment_id')->sum('amount'),
        );

        return max(0, (float) $this->opening_balance + (float) $creditSales - $unappliedPayments);
    }
}
