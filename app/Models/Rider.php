<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rider extends Model
{
    protected $attributes = ['is_active' => true, 'vehicle' => 'motorbike'];

    protected $fillable = ['user_id', 'phone', 'vehicle', 'plate_number', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereHas('user', fn (Builder $u) => $u->where('is_active', true));
    }

    public function getNameAttribute(): string
    {
        return $this->user?->name ?? 'Rider #'.$this->id;
    }
}
