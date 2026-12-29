<?php

namespace App\Notifications;

use App\Models\Todo;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TodoReminderNotification extends Notification
{
    use Queueable;

    public const TYPE = 'todo_reminder';

    public function __construct(public Todo $todo) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $daysLeft = $this->todo->daysLeft();

        return [
            'type' => self::TYPE,
            'title' => $this->title($daysLeft),
            'message' => $this->message($daysLeft),
            'todo_id' => $this->todo->id,
            'due_date' => $this->todo->due_date->toDateString(),
            'days_left' => $daysLeft,
            'is_final' => $daysLeft <= 0,
            'url' => '/todos',
            'occurred_at' => now()->toIso8601String(),
        ];
    }

    private function title(int $daysLeft): string
    {
        return match (true) {
            $daysLeft < 0 => 'Reminder overdue: '.$this->todo->title,
            $daysLeft === 0 => 'Today: '.$this->todo->title,
            $daysLeft === 1 => 'Reminder tomorrow: '.$this->todo->title,
            default => "Reminder in {$daysLeft} days: ".$this->todo->title,
        };
    }

    private function message(int $daysLeft): string
    {
        $date = $this->todo->due_date->format('D, j M Y');
        $details = $this->todo->details ? ' '.$this->todo->details : '';

        return match (true) {
            $daysLeft < 0 => "This was due on {$date} and is still open.{$details}",
            $daysLeft === 0 => "This is due today ({$date}).{$details}",
            $daysLeft === 1 => "This is due tomorrow ({$date}).{$details}",
            default => "This is due in {$daysLeft} days, on {$date}.{$details}",
        };
    }
}
