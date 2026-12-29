<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Head office to branch office chat.
 *
 * Every branch office has one conversation with the head office, identified
 * by the branch. Head-office staff can read and post in every conversation;
 * branch staff only ever see their own branch's conversation.
 */
class ChatController extends Controller
{
    /**
     * The branches the signed-in user may take part in.
     *
     * @return Collection<int, Branch>
     */
    private function visibleBranches(Request $request)
    {
        $user = $request->user();

        $query = Branch::where('business_id', $user->business_id)->orderBy('name');

        // Branch staff are limited to their own branch.
        if (! $user->canViewAllBranches()) {
            $query->where('id', $user->branch_id);
        }

        return $query->get();
    }

    /**
     * The list of conversations, newest activity first.
     */
    public function conversations(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $branches = $this->visibleBranches($request);

            if ($branches->isEmpty()) {
                return response()->json(['success' => true, 'data' => []]);
            }

            $branchIds = $branches->pluck('id');

            $lastMessages = BranchMessage::where('business_id', $user->business_id)
                ->whereIn('branch_id', $branchIds)
                ->orderByDesc('id')
                ->get(['branch_id', 'body', 'sender_id', 'created_at'])
                ->groupBy('branch_id')
                ->map(fn ($group) => $group->first());

            // A message is unread for this user when somebody else sent it and
            // it has not been marked as read.
            $unread = DB::table('branch_messages')
                ->where('business_id', $user->business_id)
                ->whereIn('branch_id', $branchIds)
                ->whereNull('read_at')
                ->where('sender_id', '!=', $user->id)
                ->select('branch_id', DB::raw('COUNT(*) as total'))
                ->groupBy('branch_id')
                ->pluck('total', 'branch_id');

            $conversations = $branches->map(function (Branch $branch) use ($lastMessages, $unread) {
                $last = $lastMessages[$branch->id] ?? null;

                return [
                    'branch_id' => $branch->id,
                    'branch_name' => $branch->name,
                    'is_default' => (bool) $branch->is_default,
                    'is_active' => (bool) $branch->is_active,
                    'last_message' => $last?->body,
                    'last_message_at' => $last?->created_at?->toIso8601String(),
                    'unread' => (int) ($unread[$branch->id] ?? 0),
                ];
            })->sortByDesc(fn ($row) => $row['last_message_at'] ?? '')->values();

            return response()->json([
                'success' => true,
                'message' => 'Conversations retrieved successfully.',
                'data' => $conversations,
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to retrieve conversations.'], 500);
        }
    }

    /**
     * The message history of one branch conversation.
     */
    public function messages(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $branchId = (int) $request->query('branch_id');
            $branch = $this->visibleBranches($request)->firstWhere('id', $branchId);

            if (! $branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to that conversation.',
                ], 403);
            }

            $messages = BranchMessage::with(['sender:id,name,branch_id'])
                ->where('business_id', $user->business_id)
                ->where('branch_id', $branchId)
                ->orderBy('id')
                ->limit(200)
                ->get()
                ->map(fn (BranchMessage $message) => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'sender_id' => $message->sender_id,
                    'sender_name' => $message->sender?->name ?? 'Unknown',
                    'sender_branch_id' => $message->sender?->branch_id,
                    'is_mine' => $message->sender_id === $user->id,
                    'read_at' => $message->read_at?->toIso8601String(),
                    'created_at' => $message->created_at?->toIso8601String(),
                ]);

            return response()->json([
                'success' => true,
                'message' => 'Messages retrieved successfully.',
                'data' => [
                    'branch' => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'is_default' => (bool) $branch->is_default,
                    ],
                    'messages' => $messages,
                ],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to retrieve messages.'], 500);
        }
    }

    /**
     * Post a message to a branch conversation.
     */
    public function send(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $validated = $request->validate([
                'branch_id' => 'required|integer',
                'body' => 'required|string|max:2000',
            ]);

            $branch = $this->visibleBranches($request)->firstWhere('id', (int) $validated['branch_id']);

            if (! $branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to that conversation.',
                ], 403);
            }

            $message = BranchMessage::create([
                'business_id' => $user->business_id,
                'branch_id' => $branch->id,
                'sender_id' => $user->id,
                'body' => $validated['body'],
            ]);

            $message->load('sender:id,name,branch_id');

            return response()->json([
                'success' => true,
                'message' => 'Message sent.',
                'data' => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'sender_id' => $message->sender_id,
                    'sender_name' => $message->sender?->name ?? 'Unknown',
                    'sender_branch_id' => $message->sender?->branch_id,
                    'is_mine' => true,
                    'read_at' => null,
                    'created_at' => $message->created_at?->toIso8601String(),
                ],
            ], 201);
        } catch (ValidationException $e) {
            // Let Laravel turn this into a 422 with the field errors.
            throw $e;
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to send the message.'], 500);
        }
    }

    /**
     * Mark every message of a conversation as read by the signed-in user.
     */
    public function markRead(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $branchId = (int) $request->input('branch_id');
            $branch = $this->visibleBranches($request)->firstWhere('id', $branchId);

            if (! $branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'You do not have access to that conversation.',
                ], 403);
            }

            $updated = BranchMessage::where('business_id', $user->business_id)
                ->where('branch_id', $branchId)
                ->whereNull('read_at')
                ->where('sender_id', '!=', $user->id)
                ->update(['read_at' => now()]);

            return response()->json([
                'success' => true,
                'message' => 'Conversation marked as read.',
                'data' => ['marked' => $updated],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to mark the conversation as read.'], 500);
        }
    }

    /**
     * A small counter used by the sidebar badge.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            $branchIds = $this->visibleBranches($request)->pluck('id');

            $total = $branchIds->isEmpty()
                ? 0
                : BranchMessage::where('business_id', $user->business_id)
                    ->whereIn('branch_id', $branchIds)
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id)
                    ->count();

            return response()->json([
                'success' => true,
                'data' => ['unread' => $total],
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'Failed to load the unread count.'], 500);
        }
    }
}
