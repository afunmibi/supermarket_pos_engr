<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Todo extends Model
{
    protected $fillable = [
        'business_id', 'user_id', 'title', 'details',
        'due_date', 'completed_at', 'last_reminded_on',
    ];

    protected $casts = [
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'last_reminded_on' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    /**
     * Days from today until the reminder date: 0 is today, -1 is yesterday.
     */
    public function daysLeft(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->due_date->startOfDay(), false);
    }

    public function isCompleted(): bool
    {
        return $this->completed_at !== null;
    }

    public function isOverdue(): bool
    {
        return ! $this->isCompleted() && $this->daysLeft() < 0;
    }
}
