<?php

namespace App\Support;

use Illuminate\Support\Str;

class LibrarySlug
{
    public const PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    private const MAX_BASE_LENGTH = 240;

    public static function fromName(string $name): string
    {
        $slug = Str::slug($name, '-', 'de');
        if (ctype_digit($slug)) {
            $slug = 'seite-'.$slug;
        }

        return rtrim(substr($slug, 0, self::MAX_BASE_LENGTH), '-') ?: 'seite';
    }

    public static function available(string $base, callable $exists): string
    {
        $slug = $base;
        for ($suffix = 2; $exists($slug); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
