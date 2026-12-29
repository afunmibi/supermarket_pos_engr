<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Reminders\TodoReminders;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            // The bell is also a to-do reminder: opening it rings anything that
            // is inside the three day window, once a day per to-do.
            TodoReminders::dispatchFor($user);

            $query = $user->notifications()->orderByDesc('created_at');

            if ($request->boolean('unread_only')) {
                $query->whereNull('read_at');
            }

            if ($request->filled('type')) {
                $query->where('data->type', $request->type);
            }

            if ($request->filled('branch_id')) {
                $query->where('data->branch_id', (int) $request->branch_id);
            }

            $notifications = $query->paginate($request->get('per_page', 20));

            $notifications->through(fn (DatabaseNotification $notification) => $this->payload($notification));

            return response()->json([
                'success' => true,
                'message' => 'Notifications retrieved successfully.',
                'data' => $notifications,
                'unread_count' => $user->unreadNotifications()->count(),
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve notifications.',
            ], 500);
        }
    }

    public function unreadCount(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            return response()->json([
                'success' => true,
                'message' => 'Unread notification count retrieved successfully.',
                'data' => [
                    'count' => $user->unreadNotifications()->count(),
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve unread notification count.',
            ], 500);
        }
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        try {
            $notification = $this->findNotification($request, $id);

            if ($notification->read_at === null) {
                $notification->markAsRead();
            }

            return response()->json([
                'success' => true,
                'message' => 'Notification marked as read.',
                'data' => [
                    'id' => $notification->id,
                    'unread_count' => $request->user()->unreadNotifications()->count(),
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to mark notification as read.',
            ], 500);
        }
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $marked = $user->unreadNotifications->count();
            $user->unreadNotifications->markAsRead();

            return response()->json([
                'success' => true,
                'message' => $marked > 0
                    ? "{$marked} notification(s) marked as read."
                    : 'No unread notifications.',
                'data' => [
                    'marked' => $marked,
                    'unread_count' => 0,
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to mark notifications as read.',
            ], 500);
        }
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        try {
            $notification = $this->findNotification($request, $id);
            $notification->delete();

            return response()->json([
                'success' => true,
                'message' => 'Notification deleted successfully.',
                'data' => [
                    'unread_count' => $request->user()->unreadNotifications()->count(),
                ],
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete notification.',
            ], 500);
        }
    }

    private function findNotification(Request $request, string $id): DatabaseNotification
    {
        return $request->user()
            ->notifications()
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DatabaseNotification $notification): array
    {
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => $data['type'] ?? 'sale_activity',
            'title' => $data['title'] ?? Str::headline($data['type'] ?? 'Branch activity'),
            'message' => $data['message'] ?? '',
            'sale_id' => $data['sale_id'] ?? null,
            'receipt_number' => $data['receipt_number'] ?? null,
            'invoice_number' => $data['invoice_number'] ?? null,
            'branch_id' => $data['branch_id'] ?? null,
            'branch_name' => $data['branch_name'] ?? null,
            'cashier_name' => $data['cashier_name'] ?? null,
            'total' => (float) ($data['total'] ?? 0),
            'amount_paid' => (float) ($data['amount_paid'] ?? 0),
            'balance' => (float) ($data['balance'] ?? 0),
            'payment_status' => $data['payment_status'] ?? null,
            'status' => $data['status'] ?? null,
            'items_count' => (int) ($data['items_count'] ?? 0),
            'refund_total' => (float) ($data['refund_total'] ?? 0),
            'todo_id' => $data['todo_id'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'days_left' => isset($data['days_left']) ? (int) $data['days_left'] : null,
            'is_final' => (bool) ($data['is_final'] ?? false),
            'url' => $data['url'] ?? null,
            'is_read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
