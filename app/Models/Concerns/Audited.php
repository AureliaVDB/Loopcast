<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Audit log: every create/update/delete is written to activity_log with the
 * user who did it (spatie/laravel-activitylog). Only changed fields are stored.
 */
trait Audited
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept(['password', 'legacy_password_md5', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'updated_at', 'created_at'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
