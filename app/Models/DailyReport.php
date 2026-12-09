<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Stored snapshot of one business day's management report (Africa/Dar_es_Salaam). */
class DailyReport extends Model
{
    protected $fillable = ['report_date', 'data', 'generated_at', 'generated_by'];

    protected function casts(): array
    {
        return ['report_date' => 'date', 'data' => 'array', 'generated_at' => 'datetime'];
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(EmailLog::class, 'reporting_date', 'report_date')->where('notification_type', 'daily_report');
    }
}
