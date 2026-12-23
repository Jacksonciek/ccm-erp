//! Tiap perintah bisnis ("jual", "terima kiriman", …) diterjemahkan menjadi jurnal.

use crate::book::*;
use crate::chart::{self, *};
use crate::money::{self, div_round, limit, rp, share, Fixed, QTY};
use crate::dates;
use serde::{Deserialize, Serialize};
use serde_json::{json, Value};
use std::collections::BTreeMap;

#[derive(Clone, Copy, Debug, Deserialize, PartialEq)]
#[serde(rename_all = "lowercase")]
pub enum Method {
    Tunai,
    Bank,
    Utang,
}
impl Method {
    fn acc(self) -> &'static str {
        match self {
            Method::Tunai => KAS,
            Method::Bank => BANK,
            Method::Utang => UTANG,
        }
    }
    fn cash(self) -> Res<&'static str> {
        if self == Method::Utang { Err("Pilih kas atau bank.".into()) } else { Ok(self.acc()) }
    }
}

#[derive(Clone, Debug, Deserialize)]
pub struct CartLine {
    pub item_id: u64,
    pub qty: i64,
    /// Harga yang dilihat kasir. Ditolak bila berbeda dengan harga resmi di database.
    pub price: i64,
}
#[derive(Clone, Debug, Deserialize)]
pub struct BuyLine {
    pub item_id: u64,
    pub qty: i64,
    pub price: Fixed,
}
#[derive(Clone, Debug, Deserialize)]
pub struct QtyLine {
    pub item_id: u64,
    pub qty: i64,
}
#[derive(Clone, Debug, Deserialize)]
pub struct JournalLine {
    pub acc: String,
    #[serde(default)]
    pub d: i64,
    #[serde(default)]
    pub c: i64,
}

#[derive(Clone, Debug, Deserialize)]
#[serde(tag = "type", rename_all = "snake_case")]
pub enum Command {
    Sale { cart: Vec<CartLine>, method: Method, #[serde(default)] bank_part: i64, #[serde(default)] discount: i64 },
    SaleReturn { items: Vec<QtyLine>, method: Method, damaged: bool },
    Purchase { contact_id: u64, items: Vec<BuyLine>, #[serde(default)] rate: Option<Fixed>, #[serde(default)] extra: i64, method: Method, #[serde(default)] transit: bool },
    Receive { items: Vec<QtyLine>, rest_lost: bool, #[serde(default)] extra: i64, method: Method },
    PurchaseReturn { items: Vec<QtyLine>, refund: i64, method: Method },
    Opening { item_id: u64, qty: i64, cost: i64 },
    Opname { item_id: u64, actual: i64 },
    Waste { item_id: u64, qty: i64 },
    RentInvoice { contact_id: u64, period: String },
    Settle { reference: String, amount: i64, method: Method },
    WriteOff { reference: String, amount: i64 },
    DepositIn { contact_id: u64, amount: i64, method: Method },
    DepositOut { reference: String, amount: i64, method: Method },
    DepositApply { reference: String, invoice: String, amount: i64 },
    Payroll { contact_id: u64, period: String, #[serde(default)] bonus: i64, #[serde(default)] cut: i64, method: Method },
    Simple { template: String, amount: i64, biz: String, method: Method },
    CashCount { expected: i64, counted: i64 },
    Manual { lines: Vec<JournalLine> },
    Reversal {},
}

#[derive(Clone, Debug, Deserialize)]
pub struct Request {
    pub key: String,
    pub date: String,
    #[serde(default)]
    pub memo: Option<String>,
    #[serde(default)]
    pub user_id: Option<u64>,
    pub command: Command,
}

/// Rincian barang di dalam `meta`, dipakai lagi saat ada retur atau penerimaan.
#[derive(Clone, Debug, Default, Deserialize, Serialize)]
pub struct Detail {
    pub item_id: u64,
    pub qty: i64,
    /// Nilai jual bersih (penjualan) atau nilai beli termasuk ongkir (pembelian).
    pub net: i64,
    pub cost: i64,
}

fn positive(v: i64, what: &str) -> Res<i64> {
    if v <= 0 { Err(format!("{what} harus lebih dari 0.")) } else { limit(v as i128) }
}
fn add<'a>(map: &mut BTreeMap<&'a str, i64>, k: &'a str, v: i64) {
    *map.entry(k).or_default() += v;
}
/// Bagian nilai untuk `qty` berikutnya; bila semua sudah diproses, jumlahnya pas tanpa sisa pembulatan.
fn slice(total: i64, done: i64, qty: i64, whole: i64) -> i64 {
    share(total, done + qty, whole) - share(total, done, whole)
}

/// Barang keluar dari stok dengan harga modal rata-rata bergerak.
struct Outflow<'a> {
    state: &'a State,
    left: BTreeMap<u64, (i64, i64)>,
    moves: Vec<Move>,
}
impl<'a> Outflow<'a> {
    fn new(state: &'a State) -> Self {
        Outflow { state, left: BTreeMap::new(), moves: vec![] }
    }
    fn take(&mut self, id: u64, qty: i64) -> Res<i64> {
        let it = self.state.item(id)?;
        let s = self.left.entry(id).or_insert((it.qty, it.value));
        if qty > s.0 {
            return Err(format!("Stok {} tidak cukup. Tersisa {} {}, perlu {} {}.", it.name, money::qty(s.0), it.uom, money::qty(qty), it.uom));
        }
        let value = if qty == s.0 { s.1 } else { share(s.1, qty, s.0).min(s.1) };
        s.0 -= qty;
        s.1 -= value;
        match self.moves.iter_mut().find(|m| m.item_id == id) {
            Some(m) => {
                m.qty -= qty;
                m.value -= value;
            }
            None => self.moves.push(Move { item_id: id, qty: -qty, value: -value }),
        }
        Ok(value)
    }
}

pub fn build(state: &State, req: &Request) -> Res<Entry> {
    let mut e = Entry { key: req.key.clone(), date: req.date.clone(), user_id: req.user_id, meta: "{}".into(), ..Default::default() };
    let memo = req.memo.as_deref().map(str::trim).filter(|m| !m.is_empty());
    let original = || state.original.as_ref().ok_or("Transaksi asal tidak ditemukan.".to_string());
    let live = |kind: &str| -> Res<&Original> {
        let o = original()?;
        if o.entry.kind != kind || o.entry.reversal_of.is_some() || o.reversed {
            return Err("Transaksi asal sudah dibatalkan atau tidak sesuai.".into());
        }
        if req.date < o.entry.date {
            return Err("Tanggal tidak boleh sebelum tanggal transaksi asal.".into());
        }
        Ok(o)
    };
    let text;

    match &req.command {
        Command::Sale { cart, method, bank_part, discount } => {
            if cart.is_empty() {
                return Err("Keranjang masih kosong.".into());
            }
            let mut out = Outflow::new(state);
            let (mut rev, mut cogs, mut inv) = (BTreeMap::new(), BTreeMap::new(), BTreeMap::new());
            let mut detail = vec![];
            for c in cart {
                let it = state.item(c.item_id)?;
                positive(c.qty, &format!("Jumlah {}", it.name))?;
                if !it.active || it.kind == "bahan" {
                    return Err(format!("{} sudah tidak dijual.", it.name));
                }
                if c.price != it.price {
                    return Err(format!("Harga {} sekarang {}, bukan {}. Muat ulang halaman kasir.", it.name, rp(it.price), rp(c.price)));
                }
                let gross = limit(div_round(c.qty as i128 * c.price as i128, QTY as i128))?;
                let mut cost = 0;
                if it.kind == "menu" {
                    if it.recipe.is_empty() {
                        return Err(format!("Resep {} belum diisi.", it.name));
                    }
                    for r in &it.recipe {
                        let v = out.take(r.item_id, limit(div_round(r.qty as i128 * c.qty as i128, QTY as i128))?)?;
                        add(&mut inv, &state.item(r.item_id)?.biz, v);
                        cost += v;
                    }
                } else {
                    cost = out.take(it.id, c.qty)?;
                    add(&mut inv, &it.biz, cost);
                }
                add(&mut rev, &it.biz, gross);
                add(&mut cogs, &it.biz, cost);
                detail.push(Detail { item_id: it.id, qty: c.qty, net: gross, cost });
            }
            let gross: i64 = rev.values().sum();
            if *discount < 0 || *discount as i128 * 100 > gross as i128 * state.max_discount as i128 {
                return Err(format!("Potongan {} melebihi batas {}% untuk pengguna ini.", rp(*discount), state.max_discount));
            }
            // Potongan dibagi rata menurut nilai tiap barang, supaya retur mengembalikan jumlah yang benar.
            let mut cut: BTreeMap<&str, i64> = BTreeMap::new();
            if *discount > 0 {
                let (mut seen, mut used) = (0, 0);
                for d in &mut detail {
                    seen += d.net;
                    let part = share(*discount, seen, gross) - used;
                    used += part;
                    d.net -= part;
                    add(&mut cut, &state.item(d.item_id)?.biz, part);
                }
            }
            let total = positive(gross - discount, "Total penjualan")?;
            let bank = if *method == Method::Bank { total } else { (*bank_part).clamp(0, total) };
            method.cash()?;
            for (acc, v) in [(KAS, total - bank), (BANK, bank)] {
                if v > 0 {
                    e.lines.push(dr(acc, v, "umum"));
                }
            }
            for (b, v) in cut { e.lines.push(dr(RETUR, v, b)); }
            for (b, v) in rev { e.lines.push(cr(chart::sales(b), v, b)); }
            for (b, v) in cogs { e.lines.push(dr(chart::cogs(b), v, b)); }
            for (b, v) in inv { e.lines.push(cr(chart::inventory(b), v, b)); }
            e.kind = "jual".into();
            e.moves = out.moves;
            e.meta = json!({ "detail": detail, "discount": discount }).to_string();
            text = "Penjualan".to_string();
        }

        Command::SaleReturn { items, method, damaged } => {
            let o = live("jual")?;
            let (mut refund, mut good, mut bad) = (BTreeMap::new(), BTreeMap::new(), BTreeMap::new());
            let mut total = 0;
            for (d, it, q, done) in followed(state, o, items)? {
                let (net, cost) = (slice(d.net, done, q, d.qty), slice(d.cost, done, q, d.qty));
                total += net;
                add(&mut refund, &it.biz, net);
                // Makanan dan minuman yang sudah dibuat tidak bisa kembali menjadi bahan.
                if it.kind == "mainan" && *damaged {
                    add(&mut bad, &it.biz, cost);
                } else if it.kind == "mainan" {
                    add(&mut good, &it.biz, cost);
                    e.moves.push(Move { item_id: it.id, qty: q, value: cost });
                }
            }
            positive(total, "Nilai retur")?;
            for (b, v) in refund { e.lines.push(dr(RETUR, v, b)); }
            e.lines.push(cr(method.cash()?, total, "umum"));
            for (b, v) in good { e.lines.extend([dr(chart::inventory(b), v, b), cr(chart::cogs(b), v, b)]); }
            for (b, v) in bad { e.lines.extend([dr(RUSAK, v, b), cr(chart::cogs(b), v, b)]); }
            e.kind = "retur".into();
            e.parent_id = Some(o.entry.id);
            e.meta = done_meta(items);
            text = format!("Retur {}", o.entry.memo);
        }

        Command::Purchase { contact_id, items, rate, extra, method, transit } => {
            if items.is_empty() {
                return Err("Isi minimal satu barang.".into());
            }
            if *extra < 0 {
                return Err("Ongkir tidak boleh minus.".into());
            }
            let c = state.contact(*contact_id)?;
            let mut detail = vec![];
            for i in items {
                let it = state.item(i.item_id)?;
                if it.kind == "menu" {
                    return Err(format!("{} adalah menu. Belilah bahan bakunya.", it.name));
                }
                if detail.iter().any(|d: &Detail| d.item_id == it.id) {
                    return Err(format!("{} diisi dua kali. Gabungkan jumlahnya.", it.name));
                }
                positive(i.qty, "Jumlah barang")?;
                let v = positive(Fixed::total(i.qty, i.price, rate.unwrap_or(Fixed::ONE))?, &format!("Harga {}", it.name))?;
                detail.push(Detail { item_id: it.id, qty: i.qty, net: v, cost: 0 });
            }
            let goods = limit(detail.iter().map(|d| d.net as i128).sum())?;
            let (mut left, last) = (*extra, detail.len() - 1);
            for (k, d) in detail.iter_mut().enumerate() {
                let part = if k == last { left } else { share(*extra, d.net, goods) };
                left -= part;
                d.net += part;
            }
            let total = limit(goods as i128 + *extra as i128)?;
            if *transit {
                e.lines.push(dr(PERJALANAN, total, "umum").tagged(&format!("{}-kirim", req.key)));
            } else {
                stock_in(state, &mut e, detail.iter().map(|d| (d.item_id, d.qty, d.net)))?;
            }
            let pay = cr(method.acc(), total, "umum");
            e.lines.push(if *method == Method::Utang { pay.tagged(&req.key) } else { pay });
            e.kind = "beli".into();
            e.contact_id = Some(c.id);
            e.meta = json!({ "detail": detail, "extra": extra, "transit": transit }).to_string();
            text = format!("Pembelian dari {}", c.name);
        }

        Command::Receive { items, rest_lost, extra, method } => {
            let o = live("beli")?;
            let line = o.entry.lines.iter().find(|l| l.acc == PERJALANAN).ok_or("Pembelian ini tidak dikirim dari jauh.")?;
            let reference = line.reference.clone().unwrap_or_default();
            state.open(&reference, PERJALANAN)?;
            if *extra < 0 {
                return Err("Biaya tambahan tidak boleh minus.".into());
            }
            let (mut arrived, mut lost, mut handled) = (vec![], 0, vec![]);
            for d in details(&o.entry)? {
                let done = o.done.get(&d.item_id).copied().unwrap_or(0);
                let q = items.iter().filter(|i| i.item_id == d.item_id).map(|i| i.qty).sum::<i64>();
                let it = state.item(d.item_id)?;
                if q < 0 || done + q > d.qty {
                    return Err(format!("{} yang belum datang hanya {} {}.", it.name, money::qty(d.qty - done), it.uom));
                }
                if q > 0 {
                    arrived.push((d.item_id, q, slice(d.net, done, q, d.qty)));
                }
                let rest = d.qty - done - q;
                if *rest_lost && rest > 0 {
                    lost += slice(d.net, done + q, rest, d.qty);
                }
                handled.push(QtyLine { item_id: d.item_id, qty: if *rest_lost { d.qty - done } else { q } });
            }
            let value: i64 = arrived.iter().map(|a| a.2).sum();
            positive(value + lost, "Jumlah barang yang datang")?;
            if arrived.is_empty() && *extra > 0 {
                return Err("Tidak ada barang yang datang untuk menanggung biaya tambahan.".into());
            }
            let mut left = *extra;
            for k in 0..arrived.len() {
                let part = if k + 1 == arrived.len() { left } else { share(*extra, arrived[k].2, value) };
                left -= part;
                arrived[k].2 += part;
            }
            stock_in(state, &mut e, arrived.into_iter())?;
            if lost > 0 {
                e.lines.push(dr(HILANG, lost, "edu"));
            }
            e.lines.push(cr(PERJALANAN, value + lost, "umum").tagged(&reference));
            if *extra > 0 {
                e.lines.push(cr(method.cash()?, *extra, "umum"));
            }
            e.kind = "datang".into();
            e.contact_id = o.entry.contact_id;
            e.parent_id = Some(o.entry.id);
            e.meta = done_meta(&handled);
            text = format!("Barang datang: {}", o.entry.memo);
        }

        Command::PurchaseReturn { items, refund, method } => {
            let o = live("beli")?;
            if o.entry.lines.iter().any(|l| l.acc == PERJALANAN) {
                return Err("Untuk kiriman jauh, catat kekurangannya lewat Terima kiriman.".into());
            }
            positive(*refund, "Uang yang dikembalikan pemasok")?;
            let mut out = Outflow::new(state);
            let (mut inv, mut cost) = (BTreeMap::new(), 0);
            for (_, it, q, _) in followed(state, o, items)? {
                let v = out.take(it.id, q)?;
                add(&mut inv, &it.biz, v);
                cost += v;
            }
            let biz = *inv.keys().next().ok_or("Isi jumlah barang yang diretur.")?;
            if *method == Method::Utang {
                let r = o.entry.lines.iter().find(|l| l.acc == UTANG).and_then(|l| l.reference.clone()).ok_or("Pembelian ini tidak dibeli dengan utang.")?;
                if state.open(&r, UTANG)?.amount < *refund {
                    return Err("Nilai retur melebihi sisa utang. Pilih pengembalian lewat kas atau bank.".into());
                }
                e.lines.push(dr(UTANG, *refund, "umum").tagged(&r));
            } else {
                e.lines.push(dr(method.acc(), *refund, "umum"));
            }
            if cost > *refund { e.lines.push(dr(RUSAK, cost - refund, biz)); }
            if cost < *refund { e.lines.push(cr(RUSAK, refund - cost, biz)); }
            for (b, v) in &inv { e.lines.push(cr(chart::inventory(b), *v, b)); }
            e.kind = "retur_beli".into();
            e.moves = out.moves;
            e.contact_id = o.entry.contact_id;
            e.parent_id = Some(o.entry.id);
            e.meta = done_meta(items);
            text = format!("Retur ke pemasok: {}", o.entry.memo);
        }

        Command::Opening { item_id, qty, cost } => {
            let it = state.item(*item_id)?;
            positive(*qty, "Stok awal")?;
            let value = positive(limit(div_round(*qty as i128 * *cost as i128, QTY as i128))?, "Harga modal")?;
            stock_in(state, &mut e, [(it.id, *qty, value)].into_iter())?;
            e.lines.push(cr(MODAL, value, "umum"));
            e.kind = "awal".into();
            text = format!("Stok awal {}", it.name);
        }

        Command::Opname { item_id, actual } => {
            let it = state.item(*item_id)?;
            let diff = actual - it.qty;
            if *actual < 0 {
                return Err("Jumlah fisik tidak boleh minus.".into());
            }
            if diff == 0 {
                return Err("Jumlah fisik sama dengan catatan. Tidak ada yang perlu dikoreksi.".into());
            }
            if it.qty == 0 {
                return Err("Barang ini belum punya harga modal. Catat lewat menu Pembelian.".into());
            }
            let value = positive(if *actual == 0 { it.value } else { share(it.value, diff.abs(), it.qty) }, "Nilai selisih")?;
            adjust(&mut e, it, diff, value);
            e.kind = "opname".into();
            text = format!("Opname {}: {} menjadi {} {}", it.name, money::qty(it.qty), money::qty(*actual), it.uom);
        }

        Command::Waste { item_id, qty } => {
            let it = state.item(*item_id)?;
            positive(*qty, "Jumlah rusak")?;
            memo.ok_or("Alasan kerusakan wajib diisi.")?;
            let value = positive(Outflow::new(state).take(it.id, *qty)?, "Nilai barang rusak")?;
            adjust(&mut e, it, -qty, value);
            e.kind = "rusak".into();
            text = String::new();
        }

        Command::RentInvoice { contact_id, period } => {
            let t = person(state, *contact_id, "penyewa")?;
            fresh_period(state, period, &format!("Sewa {} untuk bulan ini sudah ditagih.", t.name))?;
            positive(t.amount, "Harga sewa")?;
            e.lines = vec![dr(PIUTANG, t.amount, "sewa").tagged(&req.key), cr(SEWA, t.amount, "sewa")];
            e.kind = "sewa".into();
            e.contact_id = Some(t.id);
            e.period = Some(period.clone());
            text = format!("Tagihan sewa {}", t.name);
        }

        Command::Settle { reference, amount, method } => {
            let o = state.open.get(reference).ok_or("Tagihan tidak ditemukan atau sudah lunas.")?;
            within(*amount, o.amount)?;
            let name = o.contact_id.and_then(|c| state.contacts.get(&c)).map_or("", |c| c.name.as_str());
            let cash = method.cash()?;
            match o.account.as_str() {
                PIUTANG => {
                    e.lines = vec![dr(cash, *amount, "umum"), cr(PIUTANG, *amount, "sewa").tagged(reference)];
                    e.kind = "terima".into();
                    text = format!("Terima sewa {name}");
                }
                UTANG => {
                    e.lines = vec![dr(UTANG, *amount, "umum").tagged(reference), cr(cash, *amount, "umum")];
                    e.kind = "bayar".into();
                    text = format!("Bayar utang {name}");
                }
                _ => return Err("Tagihan ini tidak bisa dilunasi dari sini.".into()),
            }
            e.contact_id = o.contact_id;
        }

        Command::WriteOff { reference, amount } => {
            let o = state.open(reference, PIUTANG)?;
            within(*amount, o.amount)?;
            memo.ok_or("Alasan penghapusan wajib diisi.")?;
            e.lines = vec![dr(TAK_TERTAGIH, *amount, "sewa"), cr(PIUTANG, *amount, "sewa").tagged(reference)];
            e.kind = "hapus".into();
            e.contact_id = o.contact_id;
            text = String::new();
        }

        Command::DepositIn { contact_id, amount, method } => {
            let t = person(state, *contact_id, "penyewa")?;
            positive(*amount, "Deposit")?;
            e.lines = vec![dr(method.cash()?, *amount, "umum"), cr(DEPOSIT, *amount, "sewa").tagged(&req.key)];
            e.kind = "deposit".into();
            e.contact_id = Some(t.id);
            text = format!("Terima deposit {}", t.name);
        }

        Command::DepositOut { reference, amount, method } => {
            let o = state.open(reference, DEPOSIT)?;
            within(*amount, o.amount)?;
            e.lines = vec![dr(DEPOSIT, *amount, "sewa").tagged(reference), cr(method.cash()?, *amount, "umum")];
            e.kind = "deposit".into();
            e.contact_id = o.contact_id;
            text = "Kembalikan deposit penyewa".into();
        }

        Command::DepositApply { reference, invoice, amount } => {
            let (o, bill) = (state.open(reference, DEPOSIT)?, state.open(invoice, PIUTANG)?);
            if o.contact_id != bill.contact_id {
                return Err("Deposit dan tagihan harus milik penyewa yang sama.".into());
            }
            within(*amount, o.amount.min(bill.amount))?;
            e.lines = vec![dr(DEPOSIT, *amount, "sewa").tagged(reference), cr(PIUTANG, *amount, "sewa").tagged(invoice)];
            e.kind = "deposit".into();
            e.contact_id = o.contact_id;
            text = "Deposit dipakai untuk menutup sewa".into();
        }

        Command::Payroll { contact_id, period, bonus, cut, method } => {
            let k = person(state, *contact_id, "karyawan")?;
            fresh_period(state, period, &format!("Gaji {} untuk bulan ini sudah dibayar.", k.name))?;
            if *bonus < 0 || *cut < 0 {
                return Err("Bonus dan potongan tidak boleh minus.".into());
            }
            let net = positive(limit(k.amount as i128 + *bonus as i128 - *cut as i128)?, "Gaji bersih")?;
            e.lines = vec![dr(GAJI, net, &k.biz), cr(method.cash()?, net, "umum")];
            e.kind = "gaji".into();
            e.contact_id = Some(k.id);
            e.period = Some(period.clone());
            e.meta = json!({ "base": k.amount, "bonus": bonus, "cut": cut }).to_string();
            text = format!("Gaji {}", k.name);
        }

        Command::Simple { template, amount, biz, method } => {
            let t = TEMPLATES.iter().find(|t| t.0 == template).ok_or("Jenis transaksi tidak dikenal.")?;
            positive(*amount, "Jumlah")?;
            let cash = method.cash()?;
            let pick = |a: &'static str| if a == "$" { cash } else { a };
            e.lines = vec![dr(pick(t.2), *amount, biz), cr(pick(t.3), *amount, biz)];
            e.kind = "kas".into();
            text = t.1.into();
        }

        Command::CashCount { expected, counted } => {
            let diff = counted - expected;
            if *counted < 0 || diff == 0 {
                return Err("Tidak ada selisih kas untuk dicatat.".into());
            }
            e.lines = if diff < 0 {
                vec![dr(SELISIH_KAS, -diff, "umum"), cr(KAS, -diff, "umum")]
            } else {
                vec![dr(KAS, diff, "umum"), cr(SELISIH_KAS, diff, "umum")]
            };
            e.kind = "shift".into();
            text = format!("Kas {} {}", if diff < 0 { "kurang" } else { "lebih" }, rp(diff.abs()));
        }

        Command::Manual { lines } => {
            memo.ok_or("Keterangan jurnal wajib diisi.")?;
            for (n, l) in lines.iter().enumerate() {
                if chart::is_inventory(&l.acc) || l.acc == PERJALANAN || l.acc == DEPOSIT {
                    return Err("Akun ini hanya bisa berubah lewat menunya sendiri supaya rinciannya tetap cocok.".into());
                }
                let line = Line { acc: l.acc.clone(), biz: "umum".into(), d: l.d, c: l.c, reference: None };
                e.lines.push(if l.acc == PIUTANG || l.acc == UTANG { line.tagged(&format!("{}-{n}", req.key)) } else { line });
            }
            e.kind = "manual".into();
            text = String::new();
        }

        // Catatan lama tidak pernah dihapus: pembatalan adalah jurnal balik.
        Command::Reversal {} => {
            let o = original()?;
            let why = memo.ok_or("Alasan pembatalan wajib diisi.")?;
            if o.entry.reversal_of.is_some() {
                return Err("Jurnal balik tidak bisa dibatalkan lagi.".into());
            }
            if o.reversed {
                return Err("Transaksi ini sudah dibatalkan.".into());
            }
            if o.children > 0 {
                return Err("Transaksi ini punya retur atau penerimaan barang. Batalkan itu dulu.".into());
            }
            if req.date < o.entry.date {
                return Err("Tanggal pembatalan tidak boleh sebelum tanggal transaksi.".into());
            }
            for l in &o.entry.lines {
                // Tagihan yang lahir dari transaksi ini harus masih utuh.
                if let Some(r) = l.reference.as_ref().filter(|r| r.starts_with(&o.entry.key)) {
                    if state.open.get(r).map_or(0, |x| x.amount.abs()) != l.d + l.c {
                        return Err("Tagihan ini sudah dibayar sebagian. Batalkan dulu pembayarannya.".into());
                    }
                }
            }
            e.lines = o.entry.lines.iter().map(|l| Line { d: l.c, c: l.d, ..l.clone() }).collect();
            e.moves = o.entry.moves.iter().map(|m| Move { item_id: m.item_id, qty: -m.qty, value: -m.value }).collect();
            e.kind = o.entry.kind.clone();
            e.contact_id = o.entry.contact_id;
            e.period = o.entry.period.clone();
            e.reversal_of = Some(o.entry.id);
            e.meta = json!({ "why": why }).to_string();
            e.memo = format!("Pembatalan: {} ({why})", o.entry.memo);
            text = String::new();
        }
    }

    e.lines.retain(|l| l.d != 0 || l.c != 0);
    if e.memo.is_empty() {
        e.memo = memo.map_or(text, str::to_string);
    }
    state.check(&e)?;
    Ok(e)
}

fn details(e: &Entry) -> Res<Vec<Detail>> {
    let meta: Value = serde_json::from_str(&e.meta).map_err(|_| "Rincian transaksi asal rusak.")?;
    serde_json::from_value(meta["detail"].clone()).map_err(|_| "Rincian transaksi asal tidak lengkap.".into())
}

/// Mencocokkan barang yang diretur dengan transaksi asal: (rincian, barang, jumlah, sudah diproses).
fn followed<'a>(state: &'a State, o: &Original, items: &[QtyLine]) -> Res<Vec<(Detail, &'a Item, i64, i64)>> {
    let detail = details(&o.entry)?;
    let mut out: Vec<(Detail, &Item, i64, i64)> = vec![];
    for i in items.iter().filter(|i| i.qty != 0) {
        let it = state.item(i.item_id)?;
        let mut parts = detail.iter().filter(|d| d.item_id == i.item_id);
        let mut d = parts.next().ok_or_else(|| format!("{} tidak ada di transaksi asal.", it.name))?.clone();
        for more in parts {
            d.qty += more.qty;
            d.net += more.net;
            d.cost += more.cost;
        }
        let done = o.done.get(&i.item_id).copied().unwrap_or(0);
        if i.qty < 0 || done + i.qty > d.qty || out.iter().any(|x| x.1.id == it.id) {
            return Err(format!("{} yang bisa diretur hanya {} {}.", it.name, money::qty(d.qty - done), it.uom));
        }
        out.push((d, it, i.qty, done));
    }
    if out.is_empty() { Err("Isi jumlah barang yang diretur.".into()) } else { Ok(out) }
}

fn done_meta(items: &[QtyLine]) -> String {
    let done: BTreeMap<u64, i64> = items.iter().filter(|i| i.qty != 0).map(|i| (i.item_id, i.qty)).collect();
    json!({ "done": done }).to_string()
}

fn stock_in(state: &State, e: &mut Entry, items: impl Iterator<Item = (u64, i64, i64)>) -> Res<()> {
    let mut inv: BTreeMap<&str, i64> = BTreeMap::new();
    for (item_id, qty, value) in items {
        add(&mut inv, &state.item(item_id)?.biz, value);
        e.moves.push(Move { item_id, qty, value });
    }
    for (b, v) in inv { e.lines.push(dr(chart::inventory(b), v, b)); }
    Ok(())
}

fn adjust(e: &mut Entry, it: &Item, qty: i64, value: i64) {
    let inv = chart::inventory(&it.biz);
    e.lines = if qty < 0 {
        vec![dr(RUSAK, value, &it.biz), cr(inv, value, &it.biz)]
    } else {
        vec![dr(inv, value, &it.biz), cr(RUSAK, value, &it.biz)]
    };
    e.moves = vec![Move { item_id: it.id, qty, value: if qty < 0 { -value } else { value } }];
}

fn person<'a>(state: &'a State, id: u64, kind: &str) -> Res<&'a Contact> {
    let c = state.contact(id)?;
    if c.kind != kind || !c.active { Err(format!("{} bukan {kind} aktif.", c.name)) } else { Ok(c) }
}

fn fresh_period(state: &State, period: &str, taken: &str) -> Res<()> {
    if !dates::valid_month(period) {
        return Err("Bulan tidak valid.".into());
    }
    if state.period_taken { Err(taken.into()) } else { Ok(()) }
}

fn within(amount: i64, max: i64) -> Res<()> {
    if amount <= 0 || amount > max { Err(format!("Jumlah harus antara Rp 1 dan {}.", rp(max))) } else { Ok(()) }
}
