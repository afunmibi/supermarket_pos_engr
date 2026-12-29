<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'business_id', 'branch_id', 'name', 'company', 'phone', 'email',
        'address', 'opening_balance', 'notes', 'status',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
    ];

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function payments()
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function totalPurchases()
    {
        return $this->purchases()->whereIn('status', ['completed', 'partially_paid', 'pending', 'received'])->sum('total');
    }

    public function totalPaid()
    {
        return $this->payments()->sum('amount');
    }

    public function outstandingBalance(): float
    {
        return max(0, (float) $this->opening_balance + (float) $this->totalPurchases() - (float) $this->totalPaid());
    }
}
