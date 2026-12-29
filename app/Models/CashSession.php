<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id', 'branch_id', 'user_id', 'session_date',
        'opening_cash', 'expected_closing_cash', 'actual_closing_cash',
        'variance', 'status', 'notes', 'opened_at', 'closed_at',
    ];

    protected $casts = [
        'opening_cash' => 'decimal:2',
        'expected_closing_cash' => 'decimal:2',
        'actual_closing_cash' => 'decimal:2',
        'variance' => 'decimal:2',
        'session_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(CashTransaction::class);
    }

    public function calculateExpectedClosing(): float
    {
        $inflow = $this->transactions()->where('direction', 'in')->sum('amount');
        $outflow = $this->transactions()->where('direction', 'out')->sum('amount');

        return (float) $this->opening_cash + $inflow - $outflow;
    }
}
