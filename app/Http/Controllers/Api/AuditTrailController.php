<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AuditTrailController extends Controller
{
    /**
     * Paginated audit log for the current business.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if (! $user?->business_id) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $validated = $request->validate([
            'user_id' => 'nullable|integer',
            'action' => 'nullable|string',
            'module' => 'nullable|string',
            'record_type' => 'nullable|string',
            'record_id' => 'nullable|integer',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:100',
        ]);

        $base = AuditLog::query()->where('business_id', $user->business_id);

        // The trail of an outlet only shows the work done at that outlet, so a
        // branch never reads the head office's activity or another branch's.
        if (! $user->canViewAllBranches()) {
            $branchUserIds = User::where('business_id', $user->business_id)
                ->where('branch_id', $user->branch_id)
                ->pluck('id');

            $base->whereIn('user_id', $branchUserIds);
        }

        $this->applyFilters($base, $validated);

        $logs = (clone $base)
            ->with('user')
            ->orderByDesc('id')
            ->paginate(min(max((int) ($validated['per_page'] ?? 25), 1), 100));

        $byAction = (clone $base)
            ->selectRaw('action, count(*) as total')
            ->groupBy('action')
            ->pluck('total', 'action');

        return response()->json([
            'data' => $logs,
            'summary' => [
                'by_action' => $byAction,
                'total' => $byAction->sum(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }
        if (! empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }
        if (! empty($filters['module'])) {
            $query->where('module', $filters['module']);
        }
        if (! empty($filters['record_type'])) {
            $query->where('record_type', $filters['record_type']);
        }
        if (! empty($filters['record_id'])) {
            $query->where('record_id', $filters['record_id']);
        }
        if (! empty($filters['start_date'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['start_date'])->startOfDay());
        }
        if (! empty($filters['end_date'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['end_date'])->endOfDay());
        }
    }
}
