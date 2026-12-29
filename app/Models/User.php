<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'email',
        'password',
        'business_id',
        'branch_id',
        'phone',
        'is_active',
        'avatar',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'created_by');
    }

    public function hasPermissionToAny(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermissionTo($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Administrators see every branch in the business; other roles are scoped to their own branch.
     */
    public function canViewAllBranches(): bool
    {
        return $this->hasAnyRole(['super_admin', 'admin']);
    }

    public function canManageBranches(): bool
    {
        return $this->canViewAllBranches();
    }

    /**
     * To-dos and their reminders belong to the administrator's dashboard, so
     * only a role holding `todos.manage` may open the list or be reminded.
     */
    public function canManageTodos(): bool
    {
        return $this->checkPermissionTo('todos.manage');
    }

    /**
     * The main store is the business' default branch. It is the only outlet where a
     * customer may pay part of the bill and settle the balance later; every other
     * branch has to be settled in full.
     */
    public function isMainStore(): bool
    {
        if ($this->branch_id === null) {
            return $this->canViewAllBranches();
        }

        return (bool) $this->branch?->is_default;
    }

    /**
     * The branch a listing is limited to.
     *
     * Staff only ever work with their own outlet, so another branch's records
     * — and the head office's — are never part of their view. An administrator
     * may look at another outlet by asking for it; without a request they stay
     * on their own outlet.
     */
    public function branchScope(?int $requestedBranchId = null): ?int
    {
        if (! $this->canViewAllBranches()) {
            return $this->branch_id;
        }

        return $requestedBranchId ?? $this->branch_id;
    }
}
