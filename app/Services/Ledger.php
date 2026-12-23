<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Entry;
use App\Models\Item;
use App\Models\Setting;
use App\Models\User;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu untuk menulis ke buku.
 *
 * 1. Kunci buku, supaya hanya satu transaksi yang diproses pada satu waktu.
 * 2. Kumpulkan keadaan terbaru yang diperlukan dari database.
 * 3. Mesin Rust memutuskan: ditolak dengan alasan, atau menjadi jurnal.
 * 4. Simpan jurnal, mutasi stok, dan stok baru sekaligus. Gagal satu, batal semua.
 */
class Ledger
{
    public function __construct(private Engine $engine) {}

    /**
     * @param  string  $key  kunci unik dari pengirim; kunci yang sama mengembalikan transaksi yang sama
     * @param  array  $command  misalnya ['type' => 'waste', 'item_id' => 5, 'qty' => 2000]
     * @param  int|null  $about  nomor transaksi asal untuk retur, penerimaan, dan pembatalan
     */
    public function post(User $user, string $key, string $date, array $command, ?string $memo = null, ?int $about = null, ?int $shiftId = null): Entry
    {
        return DB::transaction(function () use ($user, $key, $date, $command, $memo, $about, $shiftId) {
            DB::table('settings')->where('key', 'ledger')->lockForUpdate()->first();

            if ($known = Entry::firstWhere('key', $key)) {
                if ($known->user_id !== $user->id) {
                    throw new RuleViolation('Transaksi ini sudah tercatat oleh pengguna lain.');
                }

                return $known;
            }

            $last = Entry::orderByDesc('id')->first(['id', 'hash']);
            $result = $this->engine->run('post', [
                'state' => $this->state($user, $command, $about),
                'request' => ['key' => $key, 'date' => $date, 'memo' => $memo, 'user_id' => $user->id, 'command' => $command],
                'last_id' => $last->id ?? 0,
                'last_hash' => $last->hash ?? '',
            ]);

            $this->store($result['entry'], $result['hash'], $result['flow'], $shiftId ?? $user->openShift()?->id);
            foreach ($result['stock'] as $id => [$qty, $value]) {
                DB::table('items')->where('id', $id)->update(['qty' => $qty, 'value' => $value]);
            }

            return Entry::findOrFail($result['entry']['id']);
        }, attempts: 3);
    }

    public function store(array $e, string $hash, array $flow, ?int $shiftId = null, ?string $createdAt = null): void
    {
        DB::table('entries')->insert([
            ...array_diff_key($e, ['lines' => 0, 'moves' => 0]), 'hash' => $hash, 'shift_id' => $shiftId,
            'flow_section' => $flow['section'], 'flow_label' => $flow['label'], 'cash' => $flow['cash'], 'created_at' => $createdAt ?? now(),
        ]);
        DB::table('lines')->insert(array_map(fn ($l) => ['entry_id' => $e['id'], ...$l], $e['lines']));
        DB::table('moves')->insert(array_map(fn ($m) => ['entry_id' => $e['id'], ...$m], $e['moves']));
    }

    /** Hanya data yang menyangkut perintah ini yang dikirim ke Rust. */
    private function state(User $user, array $command, ?int $about): array
    {
        $original = $about ? Entry::with('lines', 'moves', 'reversal')->find($about) : null;

        $itemIds = collect([$command['item_id'] ?? null])
            ->merge(array_column($command['cart'] ?? $command['items'] ?? [], 'item_id'))
            ->merge($original ? array_column($original->details(), 'item_id') : [])
            ->merge($original?->moves->pluck('item_id') ?? [])->filter()->unique();
        $items = Item::with('recipe')->findMany($itemIds);
        $items = $items->merge(Item::with('recipe')->findMany($items->flatMap->recipe->pluck('item_id')->diff($items->modelKeys())));

        $refs = collect([$command['reference'] ?? null, $command['invoice'] ?? null])->merge($original?->lines->pluck('ref') ?? [])->filter()->unique();
        $open = $this->outstanding(refs: $refs->all());

        $contacts = Contact::findMany(collect([$command['contact_id'] ?? null])->merge(array_column($open, 'contact_id'))->filter()->unique());
        $cash = DB::table('lines')->whereIn('acc', ['1-1100', '1-1200'])->groupBy('acc')->selectRaw('acc, sum(d - c) as v')->pluck('v', 'acc');

        return [
            'today' => today()->toDateString(),
            'lock_date' => Setting::read('lock_date'),
            'max_discount' => config('ccm.max_discount')[$user->role] ?? 0,
            'items' => (object) $items->keyBy('id')->map(fn (Item $i) => [
                ...$i->only('id', 'sku', 'name', 'kind', 'biz', 'uom', 'price', 'min', 'active', 'qty', 'value'),
                'recipe' => $i->recipe->map->only('item_id', 'qty')->all(),
            ])->all(),
            'contacts' => (object) $contacts->keyBy('id')->map->only('id', 'kind', 'name', 'detail', 'amount', 'biz', 'active')->all(),
            'open' => (object) $open,
            'cash' => (object) $cash->map(fn ($v) => (int) $v)->all(),
            'period_taken' => isset($command['period']) && self::periodTaken($command['type'] === 'payroll' ? 'gaji' : 'sewa', $command['contact_id'], $command['period']),
            'original' => $original ? [
                'entry' => self::export($original),
                'reversed' => $original->reversal !== null,
                'done' => (object) $original->done(),
                'children' => Entry::live()->where('parent_id', $original->id)->count(),
            ] : null,
        ];
    }

    /** Bentuk entri persis seperti yang dikenal (dan di-hash) oleh Rust. */
    public static function export(Entry $e): array
    {
        return [
            ...$e->only('id', 'key', 'kind', 'date', 'memo', 'user_id', 'contact_id', 'period', 'parent_id', 'reversal_of', 'meta'),
            'lines' => $e->lines->map(fn ($l) => ['acc' => $l->acc, 'biz' => $l->biz, 'd' => (int) $l->d, 'c' => (int) $l->c, 'ref' => $l->ref])->all(),
            'moves' => $e->moves->map(fn ($m) => ['item_id' => (int) $m->item_id, 'qty' => (int) $m->qty, 'value' => (int) $m->value])->all(),
        ];
    }

    public static function periodTaken(string $kind, int $contactId, string $period): bool
    {
        return Entry::live()->where(['kind' => $kind, 'contact_id' => $contactId, 'period' => $period])->exists();
    }

    /**
     * Utang, piutang, deposit, dan kiriman yang belum selesai.
     *
     * @return array<string, array{ref: string, account: string, amount: int, contact_id: ?int, entry_id: int}>
     */
    public function outstanding(?string $account = null, ?array $refs = null): array
    {
        return DB::table('lines')->join('entries', 'entries.id', '=', 'lines.entry_id')
            ->whereNotNull('ref')
            ->when($account, fn ($q) => $q->where('acc', $account))
            ->when($refs !== null, fn ($q) => $q->whereIn('ref', $refs))
            ->groupBy('ref', 'acc')->havingRaw('sum(d - c) <> 0')->orderByRaw('min(entry_id)')
            ->selectRaw('ref, acc, sum(d - c) as v, min(contact_id) as contact_id, min(entry_id) as entry_id')->get()
            ->mapWithKeys(fn ($r) => [$r->ref => [
                'ref' => $r->ref, 'account' => $r->acc, 'amount' => (int) $r->v * ($r->acc[0] === '2' ? -1 : 1),
                'contact_id' => $r->contact_id === null ? null : (int) $r->contact_id, 'entry_id' => (int) $r->entry_id,
            ]])->all();
    }
}
