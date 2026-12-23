<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Penulisan angka dan tanggal gaya Indonesia. */
class Fmt
{
    public static function id(float $n, int $digits = 0): string
    {
        $s = number_format(abs($n), $digits, ',', '.');

        return $digits ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    public static function neg(float $n): string
    {
        return $n < 0 ? '−' : '';
    }

    public static function rp(float $n): string
    {
        return self::neg(round($n)).'Rp '.self::id(round($n));
    }

    /** @return array{string, string} angka ringkas dan satuannya: ["15,8", "jt"] */
    public static function short(float $n): array
    {
        [$k, $unit] = match (true) {
            abs($n) >= 1e9 => [1e9, 'M'], abs($n) >= 1e6 => [1e6, 'jt'], abs($n) >= 1e3 => [1e3, 'rb'], default => [1, ''],
        };

        return [self::neg($n).self::id($n / $k, 1), $unit];
    }

    public static function brief(float $n): string
    {
        return trim(implode(' ', self::short($n)));
    }

    public static function jt(float $n): string
    {
        return 'Rp '.self::brief($n);
    }

    public static function pct(float $n): string
    {
        return self::neg($n).self::id($n * 100, 1).'%';
    }

    /** Jumlah barang disimpan dalam seperseribu satuan. */
    public static function qty(int $milli): string
    {
        return ($milli < 0 ? '−' : '').self::id($milli / 1000, 3);
    }

    /** Nilai awal untuk kotak isian angka: 1500 menjadi "1,5". */
    public static function input(int $milli): string
    {
        return $milli ? str_replace('.', '', self::id($milli / 1000, 3)) : '';
    }

    public static function acct(int $n): string
    {
        return $n === 0 ? '–' : ($n < 0 ? '('.self::id($n).')' : self::id($n));
    }

    public static function date(string $d, string $format = 'j M Y'): string
    {
        return Carbon::parse($d)->translatedFormat($format);
    }

    public static function month(string $ym, string $format = 'F Y'): string
    {
        return Carbon::parse($ym.'-01')->translatedFormat($format);
    }

    /** "1.250.000" menjadi 1250000 */
    public static function money(?string $s): int
    {
        return (int) substr(preg_replace('/\D/', '', $s ?? ''), 0, 15);
    }

    /** "1,5" atau "1.5" menjadi 1500. Null bila bukan angka yang sah. */
    public static function milli(?string $s): ?int
    {
        $s = str_replace(',', '.', trim($s ?? ''));
        if (! preg_match('/^(\d{1,9})(?:\.(\d{1,3}))?$/', $s, $m)) {
            return null;
        }

        return (int) $m[1] * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
    }
}
