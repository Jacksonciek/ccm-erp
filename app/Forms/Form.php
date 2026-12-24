<?php

namespace App\Forms;

use App\Models\Item;
use App\Models\User;
use App\Services\Ledger;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Closure;
use Illuminate\Http\Request;

/**
 * Satu isian: judul, kolom, dan apa yang terjadi saat disimpan.
 * Tampilan dan pemeriksaan data dibaca dari definisi kolom yang sama, jadi tidak bisa berbeda.
 *
 * Kolom: name, label, type (text|email|password|date|time|month|money|num|decimal|select|rows|lines|hidden), value, options, hint, full, optional, future (tanggal boleh sesudah hari ini)
 */
class Form
{
    public string $submit = 'Simpan';

    public ?string $intro = null;

    public bool $wide = false;

    /** Kelas CSS tambahan untuk susunan kolomnya. */
    public string $grid = '';

    /** Nama fungsi ringkasan langsung di app.js. */
    public ?string $live = null;

    /** Data tambahan untuk ringkasan langsung. */
    public array $data = [];

    /** @param  Closure(array, string): string  $save  menerima isian dan kunci unik, mengembalikan pesan berhasil */
    public function __construct(public string $title, public array $fields, public Closure $save)
    {
        $this->fields = array_values(array_filter($fields));
    }

    public function with(mixed ...$props): static
    {
        foreach ($props as $k => $v) {
            $this->$k = $v;
        }

        return $this;
    }

    public static function date(): array
    {
        return ['name' => 'date', 'label' => 'Tanggal', 'type' => 'date', 'value' => today()->toDateString()];
    }

    public static function method(bool $credit = false, string $value = 'bank'): array
    {
        return ['name' => 'method', 'label' => 'Dibayar lewat', 'type' => 'select', 'value' => $value,
            'options' => ['tunai' => 'Kas (tunai)', 'bank' => 'Bank / QRIS'] + ($credit ? ['utang' => 'Belum dibayar (utang)'] : [])];
    }

    /** @return array<int, string> */
    public static function items(string ...$kinds): array
    {
        return Item::whereIn('kind', $kinds)->where('active', true)->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => "$i->name ($i->uom)"])->all();
    }

    /** Memeriksa dan mengubah isian menjadi nilai yang siap dikirim ke Ledger. */
    public function read(Request $request): array
    {
        $out = [];
        foreach ($this->fields as $f) {
            $raw = $request->input($f['name']);
            $out[$f['name']] = match ($f['type'] ?? 'text') {
                'rows' => $this->rows($f, $raw),
                'lines' => $this->lines($f, $raw),
                default => $this->value($f, $raw),
            };
        }

        return $out;
    }

    private function value(array $f, mixed $raw): mixed
    {
        $label = $f['label'] ?? $f['name'];
        $type = $f['type'] ?? 'text';
        $s = is_scalar($raw) ? trim((string) $raw) : '';
        if ($s === '') {
            if (! ($f['optional'] ?? false)) {
                throw new RuleViolation("$label belum diisi.");
            }

            return match ($type) {
                'money', 'num' => 0, default => null
            };
        }

        return match ($type) {
            'money' => Fmt::money($s),
            'num' => Fmt::milli($s) ?? throw new RuleViolation("$label harus berupa angka, maksimal 3 angka di belakang koma."),
            'decimal' => preg_match('/^\d{1,12}([.,]\d{1,4})?$/', $s) ? $s : throw new RuleViolation("$label harus berupa angka."),
            'date' => preg_match('/^\d{4}-\d\d-\d\d$/', $s) ? $s : throw new RuleViolation("$label tidak valid."),
            'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $s) ? $s : throw new RuleViolation("$label tidak valid."),
            // Pilihan berupa nomor (id, 0/1) dikembalikan sebagai angka karena Rust menolak teks.
            'select' => array_key_exists($s, $f['options']) ? (ctype_digit($s) ? (int) $s : $s) : throw new RuleViolation("$label tidak ada dalam pilihan."),
            default => mb_strlen($s) <= 200 ? $s : throw new RuleViolation("$label terlalu panjang (maksimal 200 huruf)."),
        };
    }

    /** Baris yang bisa ditambah pengguna. */
    private function rows(array $f, mixed $raw): array
    {
        $rows = array_values(array_filter(is_array($raw) ? $raw : [], fn ($r) => is_array($r) && array_filter(array_diff_key($r, [$f['cols'][0]['name'] => 0]), fn ($v) => $v !== null && $v !== '')));
        if (! $rows) {
            throw new RuleViolation('Isi minimal satu baris.');
        }

        return array_map(fn ($r) => array_combine(array_column($f['cols'], 'name'), array_map(fn ($c) => $this->value($c, $r[$c['name']] ?? null), $f['cols'])), array_slice($rows, 0, 200));
    }

    /** Daftar barang yang sudah tetap; hanya jumlahnya yang diisi. */
    private function lines(array $f, mixed $raw): array
    {
        $out = [];
        foreach ($f['items'] as $id => $item) {
            $out[] = ['item_id' => $id, 'qty' => $this->value(['label' => $item['label'], 'type' => 'num', 'optional' => true], $raw[$id] ?? null)];
        }

        return $out;
    }

    /** Untuk isian yang langsung menjadi satu transaksi di buku. */
    public static function posting(User $user, string $type, Closure|string $message, ?int $about = null, array $fixed = [], ?Closure $command = null): Closure
    {
        return function (array $v, string $key) use ($user, $type, $message, $about, $fixed, $command) {
            $body = $command ? $command($v) : array_diff_key($v, ['date' => 0, 'memo' => 0]);
            app(Ledger::class)->post($user, $key, $v['date'] ?? today()->toDateString(), ['type' => $type, ...$fixed, ...$body], $v['memo'] ?? null, $about);

            return is_string($message) ? $message : $message($v);
        };
    }
}
