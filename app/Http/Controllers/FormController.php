<?php

namespace App\Http\Controllers;

use App\Forms\Form;
use App\Forms\OperationForms;
use App\Forms\OwnerForms;
use App\Forms\PurchaseForms;
use App\Forms\RosterForms;
use App\Forms\StockForms;
use App\Http\Middleware\Role;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Satu pengendali untuk semua isian: GET menampilkan, POST menyimpan. */
class FormController
{
    /** nama isian => [kelas, peran minimal] */
    private const FORMS = [
        'barang' => [StockForms::class, 'admin'], 'sembunyikan' => [StockForms::class, 'admin'], 'opname' => [StockForms::class, 'admin'],
        'rusak' => [StockForms::class, 'admin'], 'retur' => [StockForms::class, 'admin'],
        'beli' => [PurchaseForms::class, 'admin'], 'terima' => [PurchaseForms::class, 'admin'], 'kembalikan' => [PurchaseForms::class, 'admin'],
        'kontak' => [OperationForms::class, 'admin'], 'tagih' => [OperationForms::class, 'admin'], 'bayar' => [OperationForms::class, 'admin'],
        'deposit' => [OperationForms::class, 'admin'], 'pakaideposit' => [OperationForms::class, 'admin'], 'gaji' => [OperationForms::class, 'admin'],
        'kas' => [OperationForms::class, 'admin'], 'jurnal' => [OperationForms::class, 'admin'],
        'susun' => [RosterForms::class, 'admin'], 'cuti' => [RosterForms::class, 'admin'], 'absen' => [RosterForms::class, 'admin'], 'hari' => [RosterForms::class, 'admin'], 'toko' => [RosterForms::class, 'admin'],
        // Yang bisa dipakai menutupi uang hilang hanya untuk pemilik.
        'hapus' => [OperationForms::class, 'pemilik'], 'batal' => [OwnerForms::class, 'pemilik'], 'tutupbuku' => [OwnerForms::class, 'pemilik'], 'pengguna' => [OwnerForms::class, 'pemilik'],
        'bukashift' => [OwnerForms::class, 'kasir'], 'tutupshift' => [OwnerForms::class, 'kasir'],
    ];

    public function show(Request $request, string $form)
    {
        return view('dialog.isian', ['form' => $this->make($request, $form), 'action' => $request->getRequestUri(), 'key' => (string) Str::uuid()]);
    }

    public function store(Request $request, string $form)
    {
        $def = $this->make($request, $form);
        $key = (string) $request->input('_key');
        if (! Str::isUuid($key)) {
            throw new RuleViolation('Isian kedaluwarsa. Tutup lalu buka lagi.');
        }
        $message = ($def->save)($def->read($request), $key);
        $request->session()->flash('toast', $message);

        return response()->json(['message' => $message]);
    }

    private function make(Request $request, string $form): Form
    {
        [$class, $role] = self::FORMS[$form] ?? abort(404);
        abort_unless(Role::allows($request->user(), $role), 403, 'Peran Anda tidak bisa melakukan ini. Minta bantuan pemilik.');

        return app($class)->$form($request, $request->user());
    }
}
