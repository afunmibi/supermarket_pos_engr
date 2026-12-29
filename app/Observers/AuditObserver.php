<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditObserver
{
    /**
     * Attributes that should never be written to the audit log.
     *
     * @var array<int, string>
     */
    private const IGNORED = ['password', 'remember_token', 'updated_at', 'created_at'];

    public function created(Model $model): void
    {
        $this->write($model, 'created', [], $this->clean($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $changes = $this->clean($model->getChanges());

        if ($changes === []) {
            return;
        }

        $original = array_intersect_key($model->getOriginal(), $changes);

        $this->write($model, 'updated', $original, $changes);
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', $this->clean($model->getOriginal()), []);
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     */
    private function write(Model $model, string $action, array $old, array $new): void
    {
        try {
            $module = class_basename($model);
            $businessId = $this->resolveBusinessId($model);

            AuditLog::create([
                'user_id' => Auth::id(),
                'business_id' => $businessId,
                'action' => $action,
                'module' => $module,
                'record_type' => $module,
                'record_id' => $model->getKey(),
                'old_values' => $old ?: null,
                'new_values' => $new ?: null,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
                'description' => $this->describe($model, $action),
            ]);
        } catch (\Throwable $e) {
            // Auditing must never break the underlying operation.
            report($e);
        }
    }

    private function resolveBusinessId(Model $model): ?int
    {
        $value = $model->getAttribute('business_id');

        if ($value !== null) {
            return (int) $value;
        }

        if ($model instanceof Business) {
            return (int) $model->getKey();
        }

        return Auth::user()?->business_id;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function clean(array $values): array
    {
        return collect($values)
            ->reject(fn ($value, $key) => in_array($key, self::IGNORED, true))
            ->map(fn ($value) => is_scalar($value) || $value === null ? $value : (is_array($value) ? $value : (string) $value))
            ->all();
    }

    private function describe(Model $model, string $action): string
    {
        $label = class_basename($model);
        $identifier = $model->getAttribute('name')
            ?? $model->getAttribute('invoice_number')
            ?? $model->getAttribute('receipt_number')
            ?? $model->getAttribute('email')
            ?? ('#'.$model->getKey());

        return sprintf('%s %s: %s', ucfirst($action), $label, $identifier);
    }
}
