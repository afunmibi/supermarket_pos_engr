<?php

namespace App\Notifications;

use App\Models\Sale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SaleActivityNotification extends Notification
{
    use Queueable;

    public const TYPE_SALE_COMPLETED = 'sale_completed';

    public const TYPE_SALE_VOIDED = 'sale_voided';

    public const TYPE_SALE_RETURNED = 'sale_returned';

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public string $type,
        public Sale $sale,
        public array $context = [],
    ) {}

    public static function completedSale(Sale $sale, int $itemsCount): self
    {
        return new self(self::TYPE_SALE_COMPLETED, $sale, ['items_count' => $itemsCount]);
    }

    public static function voidedSale(Sale $sale): self
    {
        return new self(self::TYPE_SALE_VOIDED, $sale);
    }

    public static function returnedSale(Sale $sale, float $refundTotal, int $itemsCount): self
    {
        return new self(self::TYPE_SALE_RETURNED, $sale, [
            'refund_total' => $refundTotal,
            'items_count' => $itemsCount,
        ]);
    }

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
        $sale = $this->sale;
        $branchName = $this->context['branch_name'] ?? $sale->branch?->name ?? 'Head Office';

        return [
            'type' => $this->type,
            'title' => $this->title($branchName),
            'message' => $this->message($branchName),
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'receipt_number' => $sale->receipt_number,
            'branch_id' => $sale->branch_id,
            'branch_name' => $branchName,
            'cashier_name' => $sale->cashier_name,
            'total' => (float) $sale->total,
            'amount_paid' => (float) $sale->amount_paid,
            'balance' => (float) $sale->balance,
            'payment_status' => $sale->payment_status,
            'status' => $sale->status,
            'items_count' => (int) ($this->context['items_count'] ?? 0),
            'refund_total' => (float) ($this->context['refund_total'] ?? 0),
            'url' => '/sales/'.$sale->id,
            'occurred_at' => now()->toIso8601String(),
        ];
    }

    private function title(string $branchName): string
    {
        return match ($this->type) {
            self::TYPE_SALE_VOIDED => "Sale voided at {$branchName}",
            self::TYPE_SALE_RETURNED => "Return processed at {$branchName}",
            default => "New sale at {$branchName}",
        };
    }

    private function message(string $branchName): string
    {
        $sale = $this->sale;
        $cashier = $sale->cashier_name ?? 'Cashier';
        $receipt = $sale->receipt_number ?: $sale->invoice_number;
        $total = number_format((float) $sale->total, 2);

        return match ($this->type) {
            self::TYPE_SALE_VOIDED => "{$cashier} voided {$receipt} worth {$total} at {$branchName}. Stock has been reversed.",
            self::TYPE_SALE_RETURNED => $cashier.' processed a return of '
                .number_format((float) ($this->context['refund_total'] ?? 0), 2)
                ." on {$receipt} at {$branchName}.",
            default => "{$cashier} completed {$receipt} for {$total} "
                .'('.($sale->payment_status ?: 'paid').') at '.$branchName.'.',
        };
    }
}
