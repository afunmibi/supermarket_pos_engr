<?php

namespace App\Reminders;

use App\Models\Todo;
use App\Models\User;
use App\Notifications\TodoReminderNotification;

/**
 * The reminder bell for to-dos.
 *
 * A to-do starts ringing three days before its date, keeps ringing every day
 * after that, and the ring on the date itself is the final alert. Each to-do
 * rings at most once a day, so opening the dashboard twice does not stack up
 * duplicate bells.
 */
class TodoReminders
{
    /**
     * How many days before the date the first reminder rings.
     */
    public const LEAD_DAYS = 3;

    /**
     * Ring every reminder this user is owed today and return how many rang.
     *
     * Only a role that may open the to-do list is reminded; ringing a staff
     * member about a list they cannot open would only be noise.
     */
    public static function dispatchFor(User $user): int
    {
        if (! $user->canManageTodos()) {
            return 0;
        }

        $today = now()->startOfDay();

        $todos = Todo::query()
            ->where('user_id', $user->id)
            ->pending()
            ->whereDate('due_date', '>=', $today->toDateString())
            ->whereDate('due_date', '<=', $today->copy()->addDays(self::LEAD_DAYS)->toDateString())
            ->where(function ($query) use ($today) {
                $query->whereNull('last_reminded_on')
                    ->orWhereDate('last_reminded_on', '<', $today->toDateString());
            })
            ->orderBy('due_date')
            ->get();

        foreach ($todos as $todo) {
            $user->notify(new TodoReminderNotification($todo));

            $todo->forceFill(['last_reminded_on' => $today->toDateString()])->save();
        }

        return $todos->count();
    }

    /**
     * Ring for every user that has a reminder due today. Used by the daily
     * scheduled command.
     */
    public static function dispatchAll(): int
    {
        $sent = 0;

        User::whereIn(
            'id',
            Todo::query()->pending()->select('user_id'),
        )
            ->where('is_active', true)
            ->cursor()
            ->each(function (User $user) use (&$sent) {
                if (! $user->canManageTodos()) {
                    return;
                }

                $sent += self::dispatchFor($user);
            });

        return $sent;
    }
}
