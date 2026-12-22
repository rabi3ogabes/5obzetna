<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Unicode-aware slugs. Laravel's Str::slug() transliterates and drops Arabic
 * letters, which ruins URLs for Arabic titles. Google indexes Arabic URLs fine,
 * so we keep letters from every script and only strip punctuation.
 */
class Slug
{
    public static function make(?string $value, int $max = 90): string
    {
        $value = mb_strtolower(trim((string) $value));
        // Remove Arabic diacritics (tashkeel) and tatweel.
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value);
        $value = preg_replace('/[^\p{L}\p{N}]+/u', '-', $value);
        $value = trim($value, '-');
        $value = mb_substr($value, 0, $max);

        return trim($value, '-') ?: 'item';
    }

    /** Make a slug unique for the given query (e.g. Movie::query()). */
    public static function unique(string $value, Builder $query, ?int $ignoreId = null, string $column = 'slug'): string
    {
        $base = self::make($value);
        $slug = $base;
        $i = 2;

        while ((clone $query)->where($column, $slug)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
