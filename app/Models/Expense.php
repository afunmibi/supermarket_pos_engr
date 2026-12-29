<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use HasFactory, SoftDeletes;

    const PAYMENT_METHODS = [
        'cash',
        'bank_transfer',
        'card',
        'pos',
        'cheque',
        'moniepoint',
        'kuda',
        'opay',
        'palmpay',
        'other',
    ];

    protected $fillable = [
        'business_id',
        'branch_id',
        'expense_category_id',
        'created_by',
        'amount',
        'description',
        'payment_method',
        'expense_date',
        'reference',
        'is_salary',
        'employee_name',
        'salary_notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expense_date' => 'date',
        'is_salary' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
