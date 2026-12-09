<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

class AuditLogger
{
    /** Attributes never written to the audit trail. */
    private const REDACT = ['password', 'remember_token', 'updated_at', 'created_at'];

    public static function log(string $action, ?Model $subject = null, ?array $old = null, ?array $new = null): AuditLog
    {
        return AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old ? self::clean($old) : null,
            'new_values' => $new ? self::clean($new) : null,
            'ip_address' => app()->runningInConsole() ? null : Request::ip(),
        ]);
    }

    /** Log the dirty attributes of a model that is being / has been updated. */
    public static function logChanges(string $action, Model $model): ?AuditLog
    {
        $changes = $model->getChanges();
        $changes = array_diff_key($changes, array_flip(self::REDACT));

        if ($changes === []) {
            return null;
        }

        $old = array_intersect_key($model->getOriginal(), $changes);

        return self::log($action, $model, $old, $changes);
    }

    private static function clean(array $values): array
    {
        return array_diff_key($values, array_flip(self::REDACT));
    }
}
