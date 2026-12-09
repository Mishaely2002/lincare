<?php

namespace App\Models;

use App\Jobs\SyncSearchSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** e.g. term "mchele" ↔ synonyms ["rice"]. Mapping is applied in both directions. */
class SearchSynonym extends Model
{
    protected $fillable = ['term', 'synonyms', 'is_active'];

    protected function casts(): array
    {
        return ['synonyms' => 'array', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (SearchSynonym $s) {
            $s->term = Str::lower(trim($s->term));
            $s->synonyms = array_values(array_unique(array_filter(array_map(
                fn ($v) => Str::lower(trim((string) $v)), $s->synonyms ?? []
            ))));
        });

        static::saved(fn () => SyncSearchSettings::dispatch());
        static::deleted(fn () => SyncSearchSettings::dispatch());
    }

    /**
     * Bidirectional synonym map, keyed by lower-case term.
     *
     * @return array<string, list<string>>
     */
    public static function map(): array
    {
        $map = [];
        foreach (static::where('is_active', true)->get() as $row) {
            $group = array_values(array_unique(array_merge([$row->term], $row->synonyms ?? [])));
            foreach ($group as $word) {
                $map[$word] = array_values(array_unique(array_merge(
                    $map[$word] ?? [],
                    array_values(array_diff($group, [$word]))
                )));
            }
        }

        return $map;
    }
}
