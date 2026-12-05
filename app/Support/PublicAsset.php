<?php

namespace App\Support;

class PublicAsset
{
    public static function url(string $path): string
    {
        $file = public_path($path);

        return is_file($file)
            ? asset($path).'?v='.hash_file('xxh64', $file)
            : asset($path);
    }
}
