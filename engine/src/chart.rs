//! Bagan akun dan aturan pemetaan usaha ke akun.

use serde::Serialize;

#[derive(Clone, Copy, PartialEq, Debug, Serialize)]
#[serde(rename_all = "lowercase")]
pub enum Type {
    Aset,
    Kewajiban,
    Modal,
    Pendapatan,
    Hpp,
    Beban,
}
use Type::*;

impl Type {
    /// Akun yang bertambah di sisi debit.
    pub fn debit_normal(self) -> bool {
        matches!(self, Aset | Hpp | Beban)
    }
}

pub const UNITS: [&str; 5] = ["edu", "nasi", "booth", "sewa", "umum"];
pub const KAS: &str = "1-1100";
pub const BANK: &str = "1-1200";
pub const PIUTANG: &str = "1-1300";
pub const PERJALANAN: &str = "1-1500";
pub const UTANG: &str = "2-1100";
pub const DEPOSIT: &str = "2-1200";
pub const RETUR: &str = "4-8000";
pub const RUSAK: &str = "6-6000";
pub const SELISIH_KAS: &str = "6-6100";
pub const HILANG: &str = "6-6200";
pub const TAK_TERTAGIH: &str = "6-6300";
pub const MODAL: &str = "3-1000";
pub const GAJI: &str = "6-1000";
pub const SEWA: &str = "4-4000";

pub const ACCOUNTS: &[(&str, &str, Type)] = &[
    (KAS, "Kas", Aset),
    (BANK, "Bank & QRIS", Aset),
    (PIUTANG, "Piutang Sewa", Aset),
    ("1-1400", "Persediaan Mainan", Aset),
    ("1-1410", "Persediaan Bahan Nasimura", Aset),
    ("1-1420", "Persediaan Bahan Boothcin", Aset),
    (PERJALANAN, "Barang dalam Perjalanan", Aset),
    ("1-2100", "Peralatan", Aset),
    ("1-2900", "Akumulasi Penyusutan", Aset),
    (UTANG, "Utang Usaha", Kewajiban),
    (DEPOSIT, "Deposit Penyewa", Kewajiban),
    ("2-2100", "Utang Bank", Kewajiban),
    ("3-1000", "Modal Pemilik", Modal),
    ("3-2000", "Prive Pemilik", Modal),
    ("4-1000", "Penjualan Mainan", Pendapatan),
    ("4-2000", "Penjualan Makanan", Pendapatan),
    ("4-3000", "Penjualan Minuman", Pendapatan),
    (SEWA, "Pendapatan Sewa", Pendapatan),
    (RETUR, "Retur & Potongan Penjualan", Pendapatan),
    ("4-9000", "Pendapatan Lain-lain", Pendapatan),
    ("5-1000", "HPP Mainan", Hpp),
    ("5-2000", "HPP Makanan", Hpp),
    ("5-3000", "HPP Minuman", Hpp),
    ("6-1000", "Beban Gaji", Beban),
    ("6-2000", "Beban Listrik & Air", Beban),
    ("6-3000", "Beban Internet & Telepon", Beban),
    ("6-4000", "Beban Pemasaran", Beban),
    ("6-5000", "Beban Penyusutan", Beban),
    ("6-6000", "Barang Rusak & Selisih Stok", Beban),
    ("6-6100", "Selisih Kas", Beban),
    ("6-6200", "Barang Hilang di Perjalanan", Beban),
    ("6-6300", "Piutang Tak Tertagih", Beban),
    ("6-7000", "Beban Sewa Ruko", Beban),
    ("6-8000", "Beban Perawatan & Kebersihan", Beban),
    ("6-9000", "Beban Lain-lain", Beban),
];

/// Jenis transaksi: (kunci, nama, awalan nomor)
pub const KINDS: &[(&str, &str, &str)] = &[
    ("jual", "Penjualan", "PJ"),
    ("retur", "Retur penjualan", "RJ"),
    ("beli", "Pembelian stok", "PB"),
    ("datang", "Penerimaan kiriman", "PK"),
    ("retur_beli", "Retur ke pemasok", "RB"),
    ("bayar", "Pembayaran utang", "BU"),
    ("sewa", "Tagihan sewa", "SW"),
    ("terima", "Penerimaan sewa", "TS"),
    ("deposit", "Deposit penyewa", "DP"),
    ("hapus", "Piutang dihapus", "HP"),
    ("gaji", "Gaji karyawan", "GJ"),
    ("kas", "Kas & biaya", "KB"),
    ("shift", "Selisih kas shift", "SK"),
    ("opname", "Stok opname", "OP"),
    ("rusak", "Barang rusak", "BR"),
    ("awal", "Stok awal", "SA"),
    ("manual", "Jurnal manual", "JM"),
];

pub fn kind_name(kind: &str) -> &'static str {
    KINDS.iter().find(|k| k.0 == kind).map_or("Lainnya", |k| k.1)
}

/// Transaksi kas dua baris: (kunci, nama, debit, kredit). "$" = kas atau bank yang dipilih.
pub const TEMPLATES: &[(&str, &str, &str, &str)] = &[
    ("listrik", "Bayar listrik & air", "6-2000", "$"),
    ("internet", "Bayar internet & telepon", "6-3000", "$"),
    ("promo", "Bayar pemasaran", "6-4000", "$"),
    ("ruko", "Bayar sewa ruko", "6-7000", "$"),
    ("rawat", "Bayar perawatan & kebersihan", "6-8000", "$"),
    ("lain", "Bayar biaya lain-lain", "6-9000", "$"),
    ("masuk", "Terima pendapatan lain-lain", "$", "4-9000"),
    ("alat", "Beli peralatan (aset)", "1-2100", "$"),
    ("susut", "Catat penyusutan peralatan", "6-5000", "1-2900"),
    ("modal", "Setor modal pemilik", "$", "3-1000"),
    ("prive", "Ambil uang pribadi (prive)", "3-2000", "$"),
    ("setor", "Setor kas ke bank", BANK, KAS),
    ("tarik", "Tarik kas dari bank", KAS, BANK),
    ("pinjam", "Terima pinjaman bank", "$", "2-2100"),
    ("cicil", "Bayar pokok pinjaman bank", "2-2100", "$"),
];

pub fn account(code: &str) -> Option<&'static (&'static str, &'static str, Type)> {
    ACCOUNTS.iter().find(|a| a.0 == code)
}

pub fn sales(biz: &str) -> &'static str {
    match biz {
        "edu" => "4-1000",
        "nasi" => "4-2000",
        _ => "4-3000",
    }
}

pub fn cogs(biz: &str) -> &'static str {
    match biz {
        "edu" => "5-1000",
        "nasi" => "5-2000",
        _ => "5-3000",
    }
}

pub fn inventory(biz: &str) -> &'static str {
    match biz {
        "edu" => "1-1400",
        "nasi" => "1-1410",
        _ => "1-1420",
    }
}

pub fn is_inventory(acc: &str) -> bool {
    acc.starts_with("1-14")
}

pub fn is_cash(acc: &str) -> bool {
    acc == KAS || acc == BANK
}
