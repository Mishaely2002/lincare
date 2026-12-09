<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductImport extends Model
{
    public const MODES = [
        'upsert' => 'Create new and update existing (by SKU)',
        'create' => 'Create new products only',
        'update' => 'Update existing products only (by SKU)',
    ];

    public const STATUS_LABELS = [
        'uploaded' => 'Uploaded',
        'validating' => 'Validating',
        'validated' => 'Ready to review',
        'importing' => 'Importing',
        'completed' => 'Completed',
        'completed_with_errors' => 'Completed with errors',
        'failed' => 'Failed',
    ];

    protected $fillable = [
        'user_id', 'original_filename', 'path', 'images_zip_path', 'images_zip_filename', 'mode', 'status',
        'total_rows', 'valid_rows', 'invalid_rows', 'created_count', 'updated_count', 'images_added',
        'failed_count', 'message', 'committed_at',
    ];

    protected function casts(): array
    {
        return ['committed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ProductImportRow::class)->orderBy('row_number');
    }

    public function canCommit(): bool
    {
        return in_array($this->status, ['validated', 'completed_with_errors'], true) && $this->valid_rows > 0;
    }
}
