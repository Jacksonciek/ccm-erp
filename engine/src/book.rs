//! Keadaan buku saat ini dan penjaga gerbangnya: `check`.
//! Tidak ada entri yang boleh masuk tanpa lolos dari sini, dari mana pun asalnya.

use crate::chart::{self, *};
use crate::{dates, money};
use serde::{Deserialize, Serialize};
use sha2::{Digest, Sha256};
use std::collections::BTreeMap;

pub type Res<T> = Result<T, String>;

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Ingredient {
    pub item_id: u64,
    pub qty: i64,
}

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Item {
    pub id: u64,
    pub sku: String,
    pub name: String,
    pub kind: String,
    pub biz: String,
    pub uom: String,
    pub price: i64,
    #[serde(default)]
    pub min: i64,
    pub active: bool,
    pub qty: i64,
    pub value: i64,
    #[serde(default)]
    pub recipe: Vec<Ingredient>,
}

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Contact {
    pub id: u64,
    pub kind: String,
    pub name: String,
    #[serde(default)]
    pub detail: String,
    pub amount: i64,
    pub biz: String,
    pub active: bool,
}

#[derive(Clone, Debug, Deserialize, Serialize, PartialEq)]
pub struct Line {
    pub acc: String,
    pub biz: String,
    pub d: i64,
    pub c: i64,
    /// Nomor tagihan: menghubungkan utang/piutang dengan pelunasannya.
    #[serde(rename = "ref")]
    pub reference: Option<String>,
}

pub fn dr(acc: &str, d: i64, biz: &str) -> Line {
    Line { acc: acc.into(), biz: biz.into(), d, c: 0, reference: None }
}
pub fn cr(acc: &str, c: i64, biz: &str) -> Line {
    Line { acc: acc.into(), biz: biz.into(), d: 0, c, reference: None }
}
impl Line {
    pub fn tagged(mut self, reference: &str) -> Line {
        self.reference = Some(reference.into());
        self
    }
}

#[derive(Clone, Debug, Deserialize, Serialize, PartialEq)]
pub struct Move {
    pub item_id: u64,
    pub qty: i64,
    pub value: i64,
}

/// Urutan kolom di sini ikut menentukan sidik jari (hash). Jangan diubah setelah dipakai.
#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct Entry {
    pub id: u64,
    /// Kunci unik dari pengirim: transaksi yang terkirim dua kali tetap tercatat sekali.
    pub key: String,
    pub kind: String,
    pub date: String,
    pub memo: String,
    pub user_id: Option<u64>,
    pub contact_id: Option<u64>,
    pub period: Option<String>,
    pub parent_id: Option<u64>,
    pub reversal_of: Option<u64>,
    pub lines: Vec<Line>,
    pub moves: Vec<Move>,
    /// JSON mentah, disimpan apa adanya supaya hash bisa dihitung ulang persis.
    pub meta: String,
}

impl Entry {
    pub fn hash(&self, prev: &str) -> String {
        let body = serde_json::to_string(self).expect("entri selalu bisa ditulis");
        Sha256::digest(format!("{prev}\n{body}")).iter().map(|b| format!("{b:02x}")).collect()
    }

    pub fn cash_delta(&self) -> i64 {
        self.lines.iter().filter(|l| is_cash(&l.acc)).map(|l| l.d - l.c).sum()
    }

    /// Bagian laporan arus kas: (kelompok, nama baris)
    pub fn flow(&self) -> (&'static str, String) {
        let any = |f: fn(&str) -> bool| self.lines.iter().any(|l| f(&l.acc));
        let section = if any(|a| a.starts_with("1-2")) {
            "investasi"
        } else if any(|a| a.starts_with("3-") || a.starts_with("2-2")) {
            "pendanaan"
        } else {
            "operasi"
        };
        let label = match self.kind.as_str() {
            "kas" | "manual" => self.lines.iter().find(|l| !is_cash(&l.acc)).and_then(|l| chart::account(&l.acc)).map_or("Kas & biaya", |a| a.1),
            k => chart::kind_name(k),
        };
        (section, label.to_string())
    }
}

/// Tagihan atau titipan yang belum selesai, dikenali dari nomor `reference`.
#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Open {
    pub account: String,
    pub amount: i64,
    pub contact_id: Option<u64>,
}

/// Transaksi lama yang sedang diretur, diterima, atau dibatalkan.
#[derive(Clone, Debug, Deserialize)]
pub struct Original {
    pub entry: Entry,
    #[serde(default)]
    pub reversed: bool,
    /// Jumlah per barang yang sudah diretur/diterima lewat transaksi lanjutan.
    #[serde(default)]
    pub done: BTreeMap<u64, i64>,
    #[serde(default)]
    pub children: u32,
}

#[derive(Default, Deserialize)]
#[serde(default)]
pub struct State {
    pub today: String,
    /// Tutup buku: transaksi sampai tanggal ini tidak bisa ditambah atau diubah.
    pub lock_date: Option<String>,
    /// Batas potongan harga dalam persen untuk pengguna ini.
    pub max_discount: i64,
    pub items: BTreeMap<u64, Item>,
    pub contacts: BTreeMap<u64, Contact>,
    pub open: BTreeMap<String, Open>,
    pub cash: BTreeMap<String, i64>,
    /// Gaji/sewa untuk orang dan bulan ini sudah pernah dicatat.
    pub period_taken: bool,
    pub original: Option<Original>,
}

impl State {
    pub fn item(&self, id: u64) -> Res<&Item> {
        self.items.get(&id).ok_or_else(|| "Barang tidak ditemukan.".into())
    }
    pub fn contact(&self, id: u64) -> Res<&Contact> {
        self.contacts.get(&id).ok_or_else(|| "Kontak tidak ditemukan.".into())
    }
    pub fn open(&self, reference: &str, account: &str) -> Res<&Open> {
        self.open.get(reference).filter(|o| o.account == account && o.amount > 0).ok_or_else(|| "Tagihan tidak ditemukan atau sudah selesai.".into())
    }

    /// Mengembalikan stok sesudah transaksi, atau alasan penolakan.
    pub fn check(&self, e: &Entry) -> Res<BTreeMap<u64, (i64, i64)>> {
        if dates::parse(&e.date).is_none() {
            return Err("Tanggal tidak valid.".into());
        }
        if e.date > self.today {
            return Err("Tanggal transaksi belum terjadi. Periksa tanggal di perangkat ini.".into());
        }
        if let Some(lock) = self.lock_date.as_ref().filter(|l| e.date <= **l) {
            return Err(format!("Pembukuan sampai {lock} sudah ditutup. Pakai tanggal sesudahnya."));
        }
        if e.lines.len() < 2 {
            return Err("Jurnal minimal terdiri dari dua baris.".into());
        }
        let (mut debit, mut credit) = (0i128, 0i128);
        for l in &e.lines {
            chart::account(&l.acc).ok_or_else(|| format!("Akun {} tidak dikenal.", l.acc))?;
            if !UNITS.contains(&l.biz.as_str()) {
                return Err("Usaha tidak dikenal.".into());
            }
            if l.d < 0 || l.c < 0 || (l.d > 0) == (l.c > 0) {
                return Err("Tiap baris harus berisi debit atau kredit.".into());
            }
            debit += l.d as i128;
            credit += l.c as i128;
        }
        money::limit(debit)?;
        if debit != credit {
            return Err(format!("Debit dan kredit belum sama. Selisih {}.", money::rp((debit - credit).abs() as i64)));
        }

        let mut after: BTreeMap<u64, (i64, i64)> = BTreeMap::new();
        let mut per_acc: BTreeMap<&str, i64> = BTreeMap::new();
        for m in &e.moves {
            let it = self.item(m.item_id)?;
            let s = after.entry(m.item_id).or_insert((it.qty, it.value));
            s.0 += m.qty;
            s.1 += m.value;
            *per_acc.entry(chart::inventory(&it.biz)).or_default() += m.value;
        }
        for (id, (qty, value)) in &after {
            let it = self.item(*id)?;
            if *qty < 0 {
                return Err(format!("Stok {} tidak cukup (kurang {} {}).", it.name, money::qty(-qty), it.uom));
            }
            if *value < 0 || (*qty == 0 && *value != 0) {
                return Err(format!("Stok {} dari transaksi ini sudah terpakai. Pakai stok opname untuk koreksi.", it.name));
            }
        }
        for l in e.lines.iter().filter(|l| chart::is_inventory(&l.acc)) {
            *per_acc.entry(l.acc.as_str()).or_default() -= l.d - l.c;
        }
        if per_acc.values().any(|v| *v != 0) {
            return Err("Akun persediaan hanya bisa berubah lewat pembelian, penjualan, atau stok opname.".into());
        }

        for acc in [KAS, BANK] {
            let delta: i64 = e.lines.iter().filter(|l| l.acc == acc).map(|l| l.d - l.c).sum();
            let have = self.cash.get(acc).copied().unwrap_or(0);
            if delta < 0 && have + delta < 0 {
                let name = if acc == KAS { "Kas" } else { "Bank & QRIS" };
                return Err(format!("Saldo {name} hanya {}, kurang {}. Catat dulu uang masuk yang belum tercatat.", money::rp(have), money::rp(-(have + delta))));
            }
        }
        Ok(after)
    }

    /// Menerapkan entri ke keadaan di memori. Dipakai pembuat data demo dan tes.
    pub fn apply(&mut self, e: &Entry) -> Res<()> {
        for (id, (qty, value)) in self.check(e)? {
            let it = self.items.get_mut(&id).expect("sudah diperiksa");
            it.qty = qty;
            it.value = value;
        }
        for l in &e.lines {
            if is_cash(&l.acc) {
                *self.cash.entry(l.acc.clone()).or_default() += l.d - l.c;
            }
            if let Some(r) = &l.reference {
                let sign = if chart::account(&l.acc).unwrap().2.debit_normal() { 1 } else { -1 };
                self.open.entry(r.clone()).or_insert(Open { account: l.acc.clone(), amount: 0, contact_id: e.contact_id }).amount += sign * (l.d - l.c);
            }
        }
        self.open.retain(|_, o| o.amount != 0);
        Ok(())
    }
}
