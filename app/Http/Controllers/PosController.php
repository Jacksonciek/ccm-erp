<?php

namespace App\Http\Controllers;

use App\Models\Entry;
use App\Models\Item;
use App\Services\Ledger;
use App\Support\Fmt;
use App\Support\RuleViolation;
use Illuminate\Http\Request;

class PosController
{
    public function show(Request $request)
    {
        return view('kasir', ['items' => Item::with('recipe.item')->active()->where('kind', '<>', 'bahan')->get(), 'shift' => $request->user()->openShift()]);
    }

    public function store(Request $request, Ledger $ledger)
    {
        $user = $request->user();
        $v = $request->validate([
            'key' => 'required|uuid', 'user' => 'required|integer', 'date' => 'required|date_format:Y-m-d', 'method' => 'required|in:tunai,bank', 'discount' => 'required|integer|min:0',
            'cart' => 'required|array|min:1|max:200', 'cart.*.item_id' => 'required|integer|distinct', 'cart.*.qty' => 'required|integer|min:1', 'cart.*.price' => 'required|integer|min:0',
        ]);
        // Antrean offline tidak boleh tercatat atas nama kasir lain yang memakai perangkat yang sama.
        if ($v['user'] !== $user->id) {
            throw new RuleViolation('Penjualan ini dibuat pengguna lain. Masuk dengan akunnya untuk mengirim.');
        }
        $known = Entry::where(['key' => $v['key'], 'user_id' => $user->id])->first();
        if (! $known && ! $user->manages() && ! $user->openShift()) {
            throw new RuleViolation('Buka shift dulu sebelum berjualan.');
        }
        // Kasir tidak bisa memundurkan tanggal jauh-jauh; beberapa hari dibiarkan untuk antrean saat internet mati.
        if (! $known && ! $user->manages() && $v['date'] < today()->subDays(3)->toDateString()) {
            throw new RuleViolation('Tanggal penjualan terlalu lama. Minta admin mencatatnya.');
        }
        $entry = $known ?? $ledger->post($user, $v['key'], $v['date'], [
            'type' => 'sale', 'cart' => array_map(fn ($c) => ['item_id' => $c['item_id'], 'qty' => $c['qty'] * 1000, 'price' => $c['price']], $v['cart']),
            'method' => $v['method'], 'discount' => $v['discount'],
        ]);

        return response()->json(['id' => $entry->id, 'message' => 'Penjualan '.Fmt::rp($entry->cash).' tersimpan',
            'stock' => Item::with('recipe.item')->active()->where('kind', '<>', 'bahan')->get()->mapWithKeys(fn ($i) => [$i->id => $i->available()])]);
    }

    /** Dipakai antrean offline untuk memastikan sesi masih hidup sebelum mengirim ulang. */
    public function token(Request $request)
    {
        return response()->json(['token' => csrf_token(), 'user' => $request->user()->id]);
    }

    public function receipt(Request $request, Entry $entry)
    {
        abort_unless($entry->kind === 'jual' && ! $entry->reversal_of && ($request->user()->manages() || $entry->user_id === $request->user()->id), 404);

        return view('struk', ['e' => $entry, 'items' => Item::findMany(array_column($entry->details(), 'item_id'))->keyBy('id')]);
    }
}
