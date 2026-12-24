//! Data contoh enam bulan. Semua angka, harga, nama karyawan, dan pemasok adalah contoh.
//! Transaksinya dibuat lewat `commands::build` yang sama dengan transaksi asli.

use crate::book::*;
use crate::chart::*;
use crate::commands::{build, BuyLine, CartLine, Command, Method, Request};
use crate::dates::{add_months, month_len, weekday};
use crate::money::Fixed;
use serde::Serialize;
use std::collections::BTreeMap;

// kode, nama, harga jual, harga modal, stok minimum, bobot laku, pemasok
type Toy = (&'static str, &'static str, i64, i64, i64, f64, &'static str);
const TOYS: [Toy; 10] = [
    ("EDU-01", "Balok Kayu Susun 50 pcs", 145000, 82000, 8, 5.0, "jkt"),
    ("EDU-02", "Puzzle Peta Indonesia", 65000, 34000, 10, 8.0, "jkt"),
    ("EDU-03", "Kartu Baca Suku Kata", 45000, 21000, 12, 9.0, "jkt"),
    ("EDU-04", "Papan Hitung Sempoa", 85000, 46000, 8, 5.0, "jkt"),
    ("EDU-05", "Pasir Kinetik 1 kg", 95000, 52000, 8, 6.0, "jkt"),
    ("EDU-06", "Alat Musik Mini Set", 175000, 99000, 5, 3.0, "jkt"),
    ("EDU-07", "Magnetic Tiles 60 pcs", 325000, 188000, 5, 3.0, "cn"),
    ("EDU-08", "STEM Robot Tenaga Surya", 210000, 118000, 5, 3.0, "cn"),
    ("EDU-09", "Mikroskop Anak", 285000, 162000, 4, 2.0, "cn"),
    ("EDU-10", "Rubik Speed 3x3", 55000, 24000, 10, 7.0, "cn"),
];
// kunci, nama, satuan, harga, minimum, isi ulang sampai, usaha
type Stuff = (&'static str, &'static str, &'static str, f64, f64, f64, &'static str);
const STUFF: [Stuff; 15] = [
    ("beras", "Beras", "kg", 14500.0, 15.0, 60.0, "nasi"),
    ("telur", "Telur", "butir", 2100.0, 60.0, 240.0, "nasi"),
    ("ayam", "Ayam Fillet", "kg", 48000.0, 6.0, 24.0, "nasi"),
    ("nori", "Nori", "lembar", 1600.0, 50.0, 200.0, "nasi"),
    ("mayo", "Mayones", "kg", 42000.0, 2.0, 8.0, "nasi"),
    ("minyak", "Minyak Goreng", "liter", 18500.0, 5.0, 20.0, "nasi"),
    ("saus", "Saus Teriyaki", "liter", 52000.0, 2.0, 8.0, "nasi"),
    ("box", "Kotak Makan", "pcs", 900.0, 100.0, 500.0, "nasi"),
    ("es", "Es Batu", "kg", 2000.0, 20.0, 90.0, "booth"),
    ("teh", "Teh Seduh", "kg", 78000.0, 1.0, 4.0, "booth"),
    ("susu", "Susu UHT", "liter", 19500.0, 10.0, 45.0, "booth"),
    ("gula", "Gula Cair", "liter", 21000.0, 4.0, 16.0, "booth"),
    ("kopi", "Biji Kopi", "kg", 165000.0, 1.0, 4.0, "booth"),
    ("matcha", "Bubuk Matcha", "kg", 290000.0, 0.4, 1.6, "booth"),
    ("cup", "Gelas & Tutup", "pcs", 750.0, 150.0, 700.0, "booth"),
];
type Menu = (&'static str, &'static str, i64, &'static str, f64, &'static [(&'static str, i64)]);
const MENUS: [Menu; 8] = [
    ("NSM-01", "Nasi Ayam Teriyaki", 25000, "nasi", 9.0, &[("beras", 120), ("ayam", 100), ("saus", 30), ("minyak", 20), ("box", 1000)]),
    ("NSM-02", "Nasi Telur Mentai", 19000, "nasi", 8.0, &[("beras", 120), ("telur", 2000), ("mayo", 30), ("nori", 1000), ("minyak", 20), ("box", 1000)]),
    ("NSM-03", "Nasi Chicken Katsu", 27000, "nasi", 7.0, &[("beras", 120), ("ayam", 110), ("telur", 1000), ("minyak", 60), ("box", 1000)]),
    ("NSM-04", "Onigiri Ayam Mayo", 12000, "nasi", 8.0, &[("beras", 70), ("ayam", 30), ("mayo", 15), ("nori", 1000)]),
    ("BTC-01", "Es Teh Lemon", 10000, "booth", 12.0, &[("teh", 8), ("gula", 30), ("es", 150), ("cup", 1000)]),
    ("BTC-02", "Thai Tea", 14000, "booth", 10.0, &[("teh", 12), ("susu", 80), ("gula", 30), ("es", 150), ("cup", 1000)]),
    ("BTC-03", "Es Kopi Susu", 17000, "booth", 11.0, &[("kopi", 15), ("susu", 120), ("gula", 20), ("es", 150), ("cup", 1000)]),
    ("BTC-04", "Matcha Latte", 19000, "booth", 6.0, &[("matcha", 6), ("susu", 150), ("gula", 20), ("es", 150), ("cup", 1000)]),
];

/// Acak tetap: hari yang sama selalu menghasilkan data yang sama.
struct Rng(u64);
impl Rng {
    fn next(&mut self) -> f64 {
        self.0 = (self.0 * 1664525 + 1013904223) % 4294967296;
        self.0 as f64 / 4294967296.0
    }
    fn price(&mut self, v: f64) -> i64 {
        round(v * (0.97 + self.next() * 0.08) / 100.0) * 100
    }
}
fn round(x: f64) -> i64 { (x + 0.5).floor() as i64 }

#[derive(Serialize)]
pub struct Book {
    pub items: Vec<Item>,
    pub contacts: Vec<Contact>,
    pub entries: Vec<Stored>,
}
#[derive(Serialize)]
pub struct Stored {
    #[serde(flatten)]
    pub entry: Entry,
    pub hash: String,
}

struct Maker {
    state: State,
    ids: BTreeMap<&'static str, u64>,
    entries: Vec<Stored>,
}
impl Maker {
    fn post(&mut self, date: &str, memo: Option<&str>, command: Command) {
        let id = self.entries.len() as u64 + 1;
        self.state.period_taken = false;
        let req = Request { key: format!("demo-{id:05}"), date: date.into(), memo: memo.map(Into::into), user_id: None, command };
        let mut entry = build(&self.state, &req).unwrap_or_else(|e| panic!("data demo {date} {memo:?}: {e}"));
        entry.id = id;
        self.state.apply(&entry).expect("sudah lolos pemeriksaan");
        let hash = entry.hash(self.entries.last().map_or("", |s| &s.hash));
        self.entries.push(Stored { entry, hash });
    }
    fn simple(&mut self, date: &str, template: &str, amount: i64, method: Method) {
        self.post(date, None, Command::Simple { template: template.into(), amount, biz: "umum".into(), method });
    }
    fn qty(&self, key: &str) -> i64 { self.state.items[&self.ids[key]].qty }

    fn buy_toys(&mut self, date: &str, from: &str, fill: f64, method: Method, transit: bool) {
        let imp = from == "cn";
        let list: Vec<(&Toy, i64)> = TOYS.iter().filter(|t| t.6 == from)
            .map(|t| (t, (t.5 * fill).ceil() as i64 - self.qty(t.0) / 1000)).filter(|x| x.1 > 0).collect();
        if list.is_empty() {
            return;
        }
        // Impor: ~82% dari harga modal adalah harga barang, sisanya ongkir + bea masuk.
        let items = list.iter().map(|(t, q)| BuyLine {
            item_id: self.ids[t.0],
            qty: q * 1000,
            price: Fixed(if imp { round(t.3 as f64 * 0.82 / 2280.0 * 10.0) * 1000 } else { t.3 * 10_000 }),
        }).collect();
        let value: i64 = list.iter().map(|(t, q)| t.3 * q).sum();
        let extra = round(value as f64 * if imp { 0.18 } else { 0.02 } / 1000.0) * 1000;
        let memo = if imp { "Impor mainan dari Guangzhou" } else { "Kulakan mainan dari Jakarta" };
        let contact_id = self.ids[from];
        self.post(date, Some(memo), Command::Purchase { contact_id, items, rate: imp.then_some(Fixed(2280 * 10_000)), extra, method, transit });
    }

    fn buy_food(&mut self, date: &str, rng: &mut Rng) {
        for biz in ["nasi", "booth"] {
            let left = |m: &Maker, k: &str| m.qty(k) as f64 / 1000.0;
            let items: Vec<BuyLine> = STUFF.iter().filter(|i| i.6 == biz && left(self, i.0) < i.4 * 1.7)
                .map(|i| BuyLine { item_id: self.ids[i.0], qty: ((i.5 - left(self, i.0)) * 10.0).ceil() as i64 * 100, price: Fixed(rng.price(i.3) * 10_000) }).collect();
            if !items.is_empty() {
                let memo = if biz == "nasi" { "Belanja bahan Nasimura" } else { "Belanja bahan Boothcin" };
                let contact_id = self.ids["psr"];
                self.post(date, Some(memo), Command::Purchase { contact_id, items, rate: None, extra: 0, method: Method::Tunai, transit: false });
            }
        }
    }

    fn sell(&mut self, date: &str, biz: &str, count: i64, rng: &mut Rng) {
        let pool: Vec<(&str, f64)> = if biz == "edu" { TOYS.iter().map(|t| (t.0, t.5)).collect() } else { MENUS.iter().filter(|m| m.3 == biz).map(|m| (m.0, m.4)).collect() };
        let weight: f64 = pool.iter().map(|p| p.1).sum();
        let mut sold: Vec<(&str, i64)> = vec![];
        for _ in 0..count {
            let mut r = rng.next() * weight;
            let k = pool.iter().find(|p| { r -= p.1; r < 0.0 }).unwrap_or(&pool[0]).0;
            match sold.iter_mut().find(|s| s.0 == k) {
                Some(s) => s.1 += 1,
                None => sold.push((k, 1)),
            }
        }
        let cart: Vec<CartLine> = sold.iter().map(|(k, q)| {
            let it = &self.state.items[&self.ids[k]];
            CartLine { item_id: it.id, qty: if biz == "edu" { (q * 1000).min(it.qty) } else { q * 1000 }, price: it.price }
        }).filter(|c| c.qty > 0).collect();
        if cart.is_empty() {
            return;
        }
        let total: i64 = cart.iter().map(|c| c.qty / 1000 * c.price).sum();
        let bank_part = round(total as f64 * (0.45 + rng.next() * 0.25) / 1000.0) * 1000;
        let name = match biz { "edu" => "Edu Creative", "nasi" => "Nasimura", _ => "Boothcin" };
        self.post(date, Some(&format!("Rekap penjualan {name}")), Command::Sale { cart, method: Method::Tunai, bank_part, discount: 0 });
    }

    fn settle(&mut self, date: &str, account: &str, who: &str) {
        let id = self.ids[who];
        let found = self.state.open.iter().find(|(_, o)| o.account == account && o.contact_id == Some(id)).map(|(r, o)| (r.clone(), o.amount));
        if let Some((reference, amount)) = found {
            self.post(date, None, Command::Settle { reference, amount, method: Method::Bank });
        }
    }
}

/// `extras` menambahkan contoh fitur baru (deposit penyewa, impor di perjalanan).
pub fn make(today: &str, extras: bool) -> Book {
    let mut m = Maker { state: State { today: today.into(), max_discount: 100, ..Default::default() }, ids: BTreeMap::new(), entries: vec![] };
    let mut rng = Rng(20260701);

    let mut id = 0;
    let mut item = |m: &mut Maker, key: &'static str, sku: String, name: &str, kind: &str, biz: &str, uom: &str, price: i64, min: i64, recipe: Vec<Ingredient>| {
        id += 1;
        m.ids.insert(key, id);
        m.state.items.insert(id, Item { id, sku, name: name.into(), kind: kind.into(), biz: biz.into(), uom: uom.into(), price, min, active: true, qty: 0, value: 0, recipe });
    };
    for t in &TOYS { item(&mut m, t.0, t.0.into(), t.1, "mainan", "edu", "pcs", t.2, t.4 * 1000, vec![]); }
    for (n, i) in STUFF.iter().enumerate() { item(&mut m, i.0, format!("BHN-{:02}", n + 1), i.1, "bahan", i.6, i.2, 0, round(i.4 * 1000.0), vec![]); }
    for x in &MENUS {
        let recipe = x.5.iter().map(|(k, qty)| Ingredient { item_id: m.ids[k], qty: *qty }).collect();
        item(&mut m, x.0, x.0.into(), x.1, "menu", x.3, "porsi", x.2, 0, recipe);
    }
    let people: [(&str, &str, &str, i64, &str, &str); 13] = [
        ("jkt", "pemasok", "Grosir Mainan Jakarta", 0, "Jakarta", "umum"),
        ("cn", "pemasok", "Guangzhou Edu Toys", 0, "Impor", "umum"),
        ("psr", "pemasok", "Pasar & Toko Bahan", 0, "Lokal", "umum"),
        ("clc", "penyewa", "Creative Learning Centre", 3500000, "Ruang les lantai 2", "sewa"),
        ("ck", "penyewa", "Creativkids", 2500000, "Ruang kelas depan", "sewa"),
        ("k1", "karyawan", "Rina Wulandari", 3200000, "Penjaga toko", "edu"),
        ("k2", "karyawan", "Budi Santoso", 3800000, "Juru masak", "nasi"),
        ("k3", "karyawan", "Sari Puspita", 3000000, "Pramusaji", "nasi"),
        ("k4", "karyawan", "Andi Pratama", 3300000, "Barista", "booth"),
        // Paruh waktu, baru mulai bulan ini, jadi belum punya riwayat gaji.
        ("k5", "karyawan", "Dimas Saputra", 1500000, "Penjaga toko, paruh waktu", "edu"),
        ("k6", "karyawan", "Maya Anggraini", 1600000, "Asisten dapur, paruh waktu", "nasi"),
        ("k7", "karyawan", "Putri Amelia", 1400000, "Pramusaji, paruh waktu", "nasi"),
        ("k8", "karyawan", "Rizky Ramadhan", 1500000, "Barista, paruh waktu", "booth"),
    ];
    for (n, (key, kind, name, amount, detail, biz)) in people.into_iter().enumerate() {
        let id = n as u64 + 1;
        m.ids.insert(key, id);
        m.state.contacts.insert(id, Contact { id, kind: kind.into(), name: name.into(), detail: detail.into(), amount, biz: biz.into(), active: true });
    }

    let start = add_months(&today[..7], -5);
    let first = format!("{start}-01");
    m.simple(&first, "modal", 160_000_000, Method::Bank);
    m.simple(&first, "tarik", 15_000_000, Method::Bank);
    m.simple(&first, "alat", 48_000_000, Method::Bank);
    if extras {
        for (who, amount) in [("clc", 3_500_000), ("ck", 2_500_000)] {
            let contact_id = m.ids[who];
            m.post(&first, None, Command::DepositIn { contact_id, amount, method: Method::Bank });
        }
    }

    // Bulan pertama sepi (rugi), lalu naik dan sempat turun.
    let pace = [0.42, 0.74, 0.95, 0.88, 1.06, 1.12];
    for (n, pace) in pace.into_iter().enumerate() {
        let ym = add_months(&start, n as i32);
        let last = month_len(&ym);
        for d in 1..=last {
            let date = format!("{ym}-{d:02}");
            if date.as_str() > today {
                break;
            }
            if d == 1 {
                m.buy_toys(&date, "jkt", 6.5, if n > 0 { Method::Utang } else { Method::Bank }, false);
                if n % 2 == 0 { m.buy_toys(&date, "cn", 11.0, Method::Bank, false); }
                if n > 0 {
                    for who in ["clc", "ck"] {
                        let contact_id = m.ids[who];
                        m.post(&date, None, Command::RentInvoice { contact_id, period: ym.clone() });
                    }
                }
            }
            m.buy_food(&date, &mut rng);
            let k = pace * if matches!(weekday(&date), 0 | 6) { 1.35 } else { 0.9 };
            for (biz, low, span) in [("edu", 3.4, 4.4), ("nasi", 22.0, 12.0), ("booth", 28.0, 16.0)] {
                let count = round((low + rng.next() * span) * k);
                m.sell(&date, biz, count, &mut rng);
            }
            if d == 5 { m.settle(&date, PIUTANG, "clc"); }
            if d == 9 && n < 5 { m.settle(&date, PIUTANG, "ck"); } // bulan berjalan sengaja belum lunas
            if d == 7 || d == 20 {
                let amount = (m.state.cash[KAS] as f64 * 0.7 / 100_000.0).floor() as i64 * 100_000;
                m.simple(&date, "setor", amount, Method::Bank);
            }
            if d == 10 { let v = rng.price(3_100_000.0); m.simple(&date, "listrik", v, Method::Bank); }
            if d == 12 { m.simple(&date, "internet", 385_000, Method::Bank); }
            if d == 15 { let v = rng.price(if n == 0 { 2_500_000.0 } else { 900_000.0 }); m.simple(&date, "promo", v, Method::Bank); }
            if d == 18 { let v = rng.price(450_000.0); m.simple(&date, "rawat", v, Method::Tunai); }
            if d == 22 && n < 5 { m.settle(&date, UTANG, "jkt"); }
            if d == 28 {
                for who in ["k1", "k2", "k3", "k4"] {
                    let contact_id = m.ids[who];
                    m.post(&date, None, Command::Payroll { contact_id, period: ym.clone(), bonus: 0, cut: 0, method: Method::Bank });
                }
            }
            if d == last {
                m.simple(&date, "susut", 1_000_000, Method::Bank);
                if n >= 2 { m.simple(&date, "prive", 3_000_000, Method::Bank); }
                let egg = m.qty("telur");
                if egg > 10_000 {
                    let item_id = m.ids["telur"];
                    m.post(&date, Some("Opname: 4 telur pecah"), Command::Opname { item_id, actual: egg - 4000 });
                }
            }
        }
    }
    if extras {
        m.buy_toys(today, "cn", 9.0, Method::Bank, true);
    }
    Book { items: m.state.items.into_values().collect(), contacts: m.state.contacts.into_values().collect(), entries: m.entries }
}
