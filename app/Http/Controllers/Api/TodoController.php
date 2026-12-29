<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Todo;
use App\Reminders\TodoReminders;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TodoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            $query = Todo::where('business_id', $user->business_id)
                ->where('user_id', $user->id);

            $status = $request->get('status', 'open');

            if ($status === 'open') {
                $query->pending();
            } elseif ($status === 'done') {
                $query->whereNotNull('completed_at');
            }

            // The dashboard widget only asks for what is about to fall due.
            if ($request->boolean('upcoming')) {
                $query->pending()
                    ->whereDate('due_date', '<=', now()->addDays(TodoReminders::LEAD_DAYS)->toDateString());
            }

            $todos = $query->orderBy('due_date')->orderBy('id')->get()
                ->map(fn (Todo $todo) => $this->payload($todo));

            return response()->json([
                'success' => true,
                'message' => 'To-dos retrieved successfully.',
                'data' => $todos,
                'counts' => [
                    'open' => Todo::where('user_id', $user->id)->pending()->count(),
                    'due_soon' => Todo::where('user_id', $user->id)->pending()
                        ->whereDate('due_date', '>=', now()->toDateString())
                        ->whereDate('due_date', '<=', now()->addDays(TodoReminders::LEAD_DAYS)->toDateString())
                        ->count(),
                ],
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve to-dos.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'title' => 'required|string|max:255',
                'details' => 'nullable|string|max:2000',
                'due_date' => 'required|date',
            ]);

            $user = $request->user();

            $todo = Todo::create([
                'business_id' => $user->business_id,
                'user_id' => $user->id,
                'title' => $validated['title'],
                'details' => $validated['details'] ?? null,
                'due_date' => $validated['due_date'],
            ]);

            // A reminder that is already inside the three day window rings at
            // once, so the bell is never silent after entering a near date.
            TodoReminders::dispatchFor($user);
            $todo->refresh();

            return response()->json([
                'success' => true,
                'message' => 'To-do saved.',
                'data' => $this->payload($todo),
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save the to-do.',
            ], 500);
        }
    }

    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $user = $request->user();
            $todo = $this->findTodo($user, $id);

            $validated = $request->validate([
                'title' => 'sometimes|required|string|max:255',
                'details' => 'nullable|string|max:2000',
                'due_date' => 'sometimes|required|date',
            ]);

            // Moving the date re-arms the reminders for the new date.
            if (isset($validated['due_date']) && $validated['due_date'] !== $todo->due_date?->toDateString()) {
                $validated['last_reminded_on'] = null;
            }

            $todo->update($validated);
            TodoReminders::dispatchFor($user);

            return response()->json([
                'success' => true,
                'message' => 'To-do updated.',
                'data' => $this->payload($todo->refresh()),
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'To-do not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update the to-do.',
            ], 500);
        }
    }

    /**
     * Tick a to-do off, or put it back on the list.
     */
    public function toggle(Request $request, int $id): JsonResponse
    {
        try {
            $todo = $this->findTodo($request->user(), $id);

            $todo->forceFill([
                'completed_at' => $todo->isCompleted() ? null : now(),
            ])->save();

            return response()->json([
                'success' => true,
                'message' => $todo->isCompleted() ? 'To-do completed.' : 'To-do reopened.',
                'data' => $this->payload($todo),
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'To-do not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update the to-do.',
            ], 500);
        }
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        try {
            $this->findTodo($request->user(), $id)->delete();

            return response()->json([
                'success' => true,
                'message' => 'To-do deleted.',
                'data' => null,
            ], 200);
        } catch (ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'To-do not found.',
            ], 404);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete the to-do.',
            ], 500);
        }
    }

    private function findTodo(object $user, int $id): Todo
    {
        return Todo::where('business_id', $user->business_id)
            ->where('user_id', $user->id)
            ->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Todo $todo): array
    {
        $daysLeft = $todo->daysLeft();

        return [
            'id' => $todo->id,
            'title' => $todo->title,
            'details' => $todo->details,
            'due_date' => $todo->due_date?->toDateString(),
            'completed_at' => $todo->completed_at?->toIso8601String(),
            'is_done' => $todo->isCompleted(),
            'days_left' => $daysLeft,
            'is_overdue' => $todo->isOverdue(),
            'is_due_soon' => ! $todo->isCompleted()
                && $daysLeft >= 0
                && $daysLeft <= TodoReminders::LEAD_DAYS,
            'last_reminded_on' => $todo->last_reminded_on?->toDateString(),
        ];
    }
}
