<?php

namespace App\Support;

/** Alamat berkas publik dengan penanda versi, supaya browser tidak memakai salinan lama setelah pembaruan. */
class Aset
{
    public static function url(string $path): string
    {
        return "/$path?v=".@filemtime(public_path($path));
    }
}
