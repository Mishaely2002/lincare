<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImportRow extends Model
{
    protected $fillable = [
        'product_import_id', 'row_number', 'data', 'action', 'status', 'errors', 'warnings', 'changes', 'product_id',
    ];

    protected function casts(): array
    {
        return ['data' => 'array', 'errors' => 'array', 'warnings' => 'array', 'changes' => 'array'];
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
