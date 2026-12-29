<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id', 'branch_id', 'sale_id', 'user_id',
        'reference', 'return_date', 'total_refund', 'reason', 'notes',
    ];

    protected $casts = [
        'total_refund' => 'decimal:2',
        'return_date' => 'date',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function items()
    {
        return $this->hasMany(SalesReturnItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
