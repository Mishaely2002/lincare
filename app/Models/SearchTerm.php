<?php

namespace App\Models;

use App\Services\SearchAnalytics;
use Illuminate\Database\Eloquent\Model;

class SearchTerm extends Model
{
    protected $fillable = ['term', 'searches', 'zero_result_searches', 'clicks', 'cart_adds', 'last_result_count', 'last_searched_at'];

    protected function casts(): array
    {
        return ['last_searched_at' => 'datetime'];
    }

    /** Record one customer search (atomic upsert; safe under concurrent requests). */
    public static function record(string $query, int $results): void
    {
        SearchAnalytics::recordSearch($query, $results);
    }

    /** Share of searches that led to a product being opened, in %. */
    public function getClickRateAttribute(): float
    {
        return $this->searches ? round($this->clicks / $this->searches * 100, 1) : 0.0;
    }
}
