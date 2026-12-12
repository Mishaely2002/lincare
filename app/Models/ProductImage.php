<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    protected $fillable = ['product_id', 'path', 'alt', 'sort_order'];

    protected static function booted(): void
    {
        // Remove the stored file when the image record is deleted, but only once the
        // deletion is committed: if the surrounding save fails and rolls back, the
        // record comes back and its file must still be there.
        static::deleted(function (ProductImage $image) {
            $path = $image->path;
            if ($path) {
                DB::afterCommit(function () use ($path) {
                    if (! static::where('path', $path)->exists()) {
                        Storage::disk('public')->delete($path);
                    }
                });
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
