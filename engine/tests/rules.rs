//! Aturan bisnis dan kejadian buruk. Nama tes = janji yang harus ditepati aplikasi.

use ccm_engine::book::*;
use ccm_engine::chart::*;
use ccm_engine::commands::{build, Request};
use ccm_engine::{demo, money, project, verify};
use serde_json::{json, Value};
use std::collections::BTreeMap;

struct Shop {
    state: State,
    entries: Vec<Entry>,
    children: BTreeMap<u64, Vec<u64>>,
}

impl Shop {
    fn new() -> Shop {
        let item = |id: u64, name: &str, kind: &str, biz: &str, price: i64, recipe: Value| json!({ "id": id, "sku": name, "name": name, "kind": kind, "biz": biz, "uom": "pcs", "price": price, "active": true, "qty": 0, "value": 0, "recipe": recipe });
        let person = |id: u64, kind: &str, amount: i64, biz: &str| json!({ "id": id, "kind": kind, "name": kind, "amount": amount, "biz": biz, "active": true });
        let state = serde_json::from_value(json!({
            "today": "2026-06-30", "max_discount": 10,
            "items": {
                "1": item(1, "Puzzle", "mainan", "edu", 65000, json!([])),
                "2": item(2, "Telur", "bahan", "nasi", 0, json!([])),
                "3": item(3, "Nasi Telur", "menu", "nasi", 19000, json!([{ "item_id": 2, "qty": 2000 }])),
                "4": item(4, "Robot", "mainan", "edu", 210000, json!([])),
            },
            "contacts": { "1": person(1, "pemasok", 0, "umum"), "2": person(2, "penyewa", 3_500_000, "sewa"), "3": person(3, "karyawan", 3_000_000, "nasi") },
        })).unwrap();
        let mut s = Shop { state, entries: vec![], children: BTreeMap::new() };
        s.ok("2026-01-01", json!({ "type": "simple", "template": "modal", "amount": 50_000_000, "biz": "umum", "method": "bank" }));
        s.ok("2026-01-01", json!({ "type": "simple", "template": "tarik", "amount": 10_000_000, "biz": "umum", "method": "tunai" }));
        s
    }
    fn request(&self, date: &str, command: Value) -> Request {
        serde_json::from_value(json!({ "key": format!("k{:03}", self.entries.len() + 1), "date": date, "memo": command.get("memo"), "command": command })).unwrap()
    }
    fn send(&mut self, date: &str, command: Value) -> Result<Entry, String> {
        let mut e = build(&self.state, &self.request(date, command))?;
        e.id = self.entries.len() as u64 + 1;
        self.state.apply(&e)?;
        if let Some(p) = e.parent_id { self.children.entry(p).or_default().push(e.id); }
        self.entries.push(e.clone());
        Ok(e)
    }
    fn ok(&mut self, date: &str, command: Value) -> Entry { self.send(date, command.clone()).unwrap_or_else(|e| panic!("{command}: {e}")) }
    fn no(&mut self, date: &str, command: Value, why: &str) {
        let before = (self.state.cash.clone(), self.entries.len());
        let err = self.send(date, command.clone()).expect_err(&format!("seharusnya ditolak: {command}"));
        assert!(err.contains(why), "alasan '{err}' tidak memuat '{why}'");
        assert_eq!(before, (self.state.cash.clone(), self.entries.len()), "penolakan tidak boleh mengubah buku");
    }
    /// Menyiapkan transaksi asal seperti yang dilakukan Laravel.
    fn about(&mut self, id: u64) -> &mut Self {
        let gone = |x: u64| self.entries.iter().any(|e| e.reversal_of == Some(x));
        let mut done: BTreeMap<u64, i64> = BTreeMap::new();
        let live: Vec<u64> = self.children.get(&id).into_iter().flatten().copied().filter(|c| !gone(*c)).collect();
        for c in &live {
            let meta: Value = serde_json::from_str(&self.entries[*c as usize - 1].meta).unwrap();
            for (k, v) in meta["done"].as_object().unwrap() { *done.entry(k.parse().unwrap()).or_default() += v.as_i64().unwrap(); }
        }
        self.state.original = Some(Original { entry: self.entries[id as usize - 1].clone(), reversed: gone(id), done, children: live.len() as u32 });
        self
    }
    fn bal(&self, acc: &str) -> i64 { self.entries.iter().flat_map(|e| &e.lines).filter(|l| l.acc == acc).map(|l| l.d - l.c).sum() }
    fn stock(&self, id: u64) -> (i64, i64) { (self.state.items[&id].qty, self.state.items[&id].value) }
    fn verify(&self, change: impl Fn(&mut Vec<Value>)) -> verify::Output {
        let stock: BTreeMap<String, Value> = self.state.items.values().map(|i| (i.id.to_string(), json!([i.name, i.qty, i.value]))).collect();
        let (mut prev, mut rows) = (String::new(), vec![]);
        for e in &self.entries {
            prev = e.hash(&prev);
            let mut v = serde_json::to_value(e).unwrap();
            v["hash"] = json!(prev);
            rows.push(v);
        }
        change(&mut rows);
        let text = std::iter::once(json!({ "stock": stock })).chain(rows).map(|v| v.to_string()).collect::<Vec<_>>().join("\n");
        verify::run(text.as_bytes()).unwrap()
    }
}
fn buy(item: u64, qty: i64, price: &str, method: &str) -> Value {
    json!({ "type": "purchase", "contact_id": 1, "items": [{ "item_id": item, "qty": qty, "price": price }], "method": method })
}
fn sale(item: u64, qty: i64, price: i64, discount: i64) -> Value {
    json!({ "type": "sale", "cart": [{ "item_id": item, "qty": qty, "price": price }], "method": "tunai", "discount": discount })
}

#[test]
fn harga_modal_rata_rata_dan_hpp() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(1, 10_000, "30000", "bank"));
    s.ok("2026-02-02", buy(1, 10_000, "40000", "bank"));
    s.ok("2026-02-03", sale(1, 3_000, 65000, 0));
    assert_eq!(s.bal("5-1000"), 105_000);
    assert_eq!(s.stock(1), (17_000, 595_000));
}

#[test]
fn stok_kurang_ditolak_termasuk_bahan_di_resep() {
    let mut s = Shop::new();
    s.no("2026-02-01", sale(1, 1_000, 65000, 0), "tidak cukup");
    s.ok("2026-02-01", buy(2, 3_000, "2000", "tunai"));
    s.no("2026-02-01", sale(3, 2_000, 19000, 0), "Telur tidak cukup");
    s.ok("2026-02-01", sale(3, 1_000, 19000, 0));
    assert_eq!(s.stock(2), (1_000, 2_000));
}

#[test]
fn kasir_tidak_bisa_mengubah_harga_atau_memberi_potongan_besar() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(1, 10_000, "30000", "bank"));
    s.no("2026-02-02", sale(1, 1_000, 1000, 0), "Harga Puzzle");
    s.no("2026-02-02", sale(1, 1_000, 65000, 6501), "melebihi batas 10%");
    s.no("2026-02-02", sale(1, 1_000, 65000, -5), "melebihi batas");
    s.no("2026-02-02", sale(1, -1_000, 65000, 0), "lebih dari 0");
    s.ok("2026-02-02", sale(1, 1_000, 65000, 6500));
    assert_eq!(s.bal(RETUR), 6500, "potongan terlihat di laporan");
}

#[test]
fn kas_tidak_bisa_minus_dan_angka_salah_ketik_ditolak() {
    let mut s = Shop::new();
    s.no("2026-02-01", json!({ "type": "simple", "template": "prive", "amount": 10_000_001, "biz": "umum", "method": "tunai" }), "Saldo Kas hanya Rp 10.000.000, kurang Rp 1");
    s.no("2026-02-01", buy(1, 1_000_000_000_000, "99999999999", "utang"), "terlalu besar");
    s.no("2026-02-01", json!({ "type": "simple", "template": "modal", "amount": i64::MAX, "biz": "umum", "method": "bank" }), "terlalu besar");
}

#[test]
fn tanggal_masa_depan_dan_buku_yang_sudah_ditutup_ditolak() {
    let mut s = Shop::new();
    s.no("2026-07-01", buy(1, 1_000, "30000", "bank"), "belum terjadi");
    s.no("2026-02-30", buy(1, 1_000, "30000", "bank"), "tidak valid");
    s.state.lock_date = Some("2026-02-28".into());
    s.no("2026-02-28", buy(1, 1_000, "30000", "bank"), "sudah ditutup");
    s.ok("2026-03-01", buy(1, 1_000, "30000", "bank"));
}

#[test]
fn impor_datang_sebagian_lalu_sisanya_hilang() {
    let mut s = Shop::new();
    let mut p = buy(4, 10_000, "52.5", "bank");
    p["rate"] = json!("2280");
    p["extra"] = json!(100_003);
    p["transit"] = json!(true);
    let e = s.ok("2026-02-01", p);
    assert_eq!((s.bal(PERJALANAN), s.stock(4)), (1_297_003, (0, 0)), "belum datang, belum bisa dijual");
    s.no("2026-02-02", sale(4, 1_000, 210000, 0), "tidak cukup");

    let recv = |qty: i64, lost: bool, extra: i64| json!({ "type": "receive", "items": [{ "item_id": 4, "qty": qty }], "rest_lost": lost, "extra": extra, "method": "tunai" });
    s.about(e.id).no("2026-03-01", recv(11_000, false, 0), "belum datang hanya 10");
    s.about(e.id).ok("2026-03-01", recv(6_000, false, 50_000));
    s.about(e.id).ok("2026-04-01", recv(3_000, true, 0));
    assert_eq!(s.bal(PERJALANAN), 0);
    assert_eq!(s.stock(4).0, 9_000);
    assert_eq!(s.stock(4).1 + s.bal(HILANG), 1_297_003 + 50_000, "tidak ada rupiah yang lenyap tanpa catatan");
    s.about(e.id).no("2026-04-02", recv(1_000, false, 0), "sudah selesai");
    s.about(e.id).no("2026-04-02", json!({ "type": "reversal", "memo": "salah" }), "penerimaan barang");
}

#[test]
fn retur_pelanggan_tidak_bisa_melebihi_pembelian() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(1, 10_000, "33333", "bank"));
    let e = s.ok("2026-02-02", sale(1, 3_000, 65000, 10_001));
    let kas = s.bal(KAS);
    let ret = |qty: i64, damaged: bool| json!({ "type": "sale_return", "items": [{ "item_id": 1, "qty": qty }], "method": "tunai", "damaged": damaged });
    s.about(e.id).ok("2026-02-03", ret(1_000, false));
    s.about(e.id).no("2026-02-03", ret(3_000, false), "hanya 2");
    s.about(e.id).ok("2026-02-04", ret(2_000, true));
    assert_eq!(kas - s.bal(KAS), 195_000 - 10_001, "uang kembali sebesar yang dibayar, bukan harga penuh");
    assert_eq!((s.stock(1).0, s.bal("5-1000"), s.bal(RUSAK)), (8_000, 0, 66_666));
}

#[test]
fn retur_makanan_mengembalikan_uang_bukan_bahan() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(2, 10_000, "2000", "tunai"));
    let e = s.ok("2026-02-02", sale(3, 2_000, 19000, 0));
    let r = s.about(e.id).ok("2026-02-02", json!({ "type": "sale_return", "items": [{ "item_id": 3, "qty": 1000 }], "method": "tunai", "damaged": false }));
    assert!(r.moves.is_empty());
    assert_eq!(s.stock(2).0, 6_000);
}

#[test]
fn barang_cacat_dikembalikan_ke_pemasok_mengurangi_utang() {
    let mut s = Shop::new();
    let e = s.ok("2026-02-01", buy(1, 10_000, "30000", "utang"));
    let ret = |qty: i64, refund: i64| json!({ "type": "purchase_return", "items": [{ "item_id": 1, "qty": qty }], "refund": refund, "method": "utang" });
    s.about(e.id).no("2026-02-02", ret(2_000, 300_001), "melebihi sisa utang");
    s.about(e.id).ok("2026-02-02", ret(2_000, 50_000));
    assert_eq!((s.bal(UTANG), s.bal(RUSAK), s.stock(1).0), (-250_000, 10_000, 8_000));
}

#[test]
fn penyewa_menunggak_lalu_pergi() {
    let mut s = Shop::new();
    let dep = s.ok("2026-01-02", json!({ "type": "deposit_in", "contact_id": 2, "amount": 2_000_000, "method": "bank" }));
    let bill = s.ok("2026-02-01", json!({ "type": "rent_invoice", "contact_id": 2, "period": "2026-02" }));
    s.state.period_taken = true;
    s.no("2026-02-01", json!({ "type": "rent_invoice", "contact_id": 2, "period": "2026-02" }), "sudah ditagih");
    s.state.period_taken = false;
    s.no("2026-03-01", json!({ "type": "deposit_apply", "reference": dep.key, "invoice": bill.key, "amount": 2_000_001 }), "antara");
    s.ok("2026-03-01", json!({ "type": "deposit_apply", "reference": dep.key, "invoice": bill.key, "amount": 2_000_000 }));
    s.no("2026-03-02", json!({ "type": "write_off", "reference": bill.key, "amount": 1_500_000 }), "Alasan");
    s.ok("2026-03-02", json!({ "type": "write_off", "reference": bill.key, "amount": 1_500_000, "memo": "Penyewa pindah" }));
    assert_eq!((s.bal(DEPOSIT), s.bal(PIUTANG), s.bal(TAK_TERTAGIH)), (0, 0, 1_500_000));
    s.about(bill.id).no("2026-03-03", json!({ "type": "reversal", "memo": "x" }), "sudah dibayar sebagian");
}

#[test]
fn gaji_tidak_bisa_dibayar_dua_kali() {
    let mut s = Shop::new();
    let pay = json!({ "type": "payroll", "contact_id": 3, "period": "2026-02", "bonus": 0, "cut": 0, "method": "bank" });
    s.ok("2026-02-28", pay.clone());
    s.state.period_taken = true;
    s.no("2026-02-28", pay, "sudah dibayar");
}

#[test]
fn barang_rusak_opname_dan_selisih_kas() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(2, 100_000, "2000", "tunai"));
    s.no("2026-02-02", json!({ "type": "waste", "item_id": 2, "qty": 10_000 }), "Alasan");
    s.ok("2026-02-02", json!({ "type": "waste", "item_id": 2, "qty": 10_000, "memo": "Listrik padam" }));
    s.ok("2026-02-03", json!({ "type": "opname", "item_id": 2, "actual": 88_000 }));
    s.ok("2026-02-03", json!({ "type": "cash_count", "expected": 500_000, "counted": 480_000 }));
    assert_eq!((s.bal(RUSAK), s.bal(SELISIH_KAS), s.stock(2)), (24_000, 20_000, (88_000, 176_000)));
}

#[test]
fn pembatalan_mengembalikan_semuanya_dan_hanya_sekali() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(1, 10_000, "30000", "bank"));
    let (stock, cash) = (s.stock(1), s.state.cash.clone());
    let e = s.ok("2026-02-02", sale(1, 4_000, 65000, 0));
    s.about(e.id).no("2026-02-03", json!({ "type": "reversal" }), "Alasan pembatalan");
    s.about(e.id).ok("2026-02-03", json!({ "type": "reversal", "memo": "Salah input" }));
    assert_eq!((stock, cash), (s.stock(1), s.state.cash.clone()));
    s.about(e.id).no("2026-02-03", json!({ "type": "reversal", "memo": "lagi" }), "sudah dibatalkan");
}

#[test]
fn jurnal_manual_tidak_bisa_merusak_stok_atau_timpang() {
    let mut s = Shop::new();
    let j = |a: &str, d: i64, b: &str, c: i64| json!({ "type": "manual", "memo": "tes", "lines": [{ "acc": a, "d": d }, { "acc": b, "c": c }] });
    s.no("2026-02-01", j("1-1400", 100, BANK, 100), "menunya sendiri");
    s.no("2026-02-01", j("6-9000", 100, BANK, 99), "Selisih Rp 1");
    s.no("2026-02-01", j("9-9999", 100, BANK, 100), "tidak dikenal");
    s.ok("2026-02-01", j("6-9000", 100, BANK, 100));
}

#[test]
fn database_yang_diutak_atik_ketahuan() {
    let mut s = Shop::new();
    s.ok("2026-02-01", buy(1, 10_000, "30000", "bank"));
    s.ok("2026-02-02", sale(1, 4_000, 65000, 0));
    assert!(s.verify(|_| {}).ok);
    // Angka diubah rapi di kedua sisi: neraca tetap seimbang, tetapi sidik jarinya tidak cocok.
    let r = s.verify(|v| { v[1]["lines"][0]["d"] = json!(1); v[1]["lines"][1]["c"] = json!(1); });
    assert!(!r.ok);
    assert!(!s.verify(|v| { v[3]["memo"] = json!("lain"); }).ok, "keterangan diubah");
    assert!(!s.verify(|v| { v.remove(2); }).ok, "transaksi dihapus");
    assert!(!s.verify(|v| { v[3]["user_id"] = json!(9); }).ok, "pelaku diganti");
}

#[test]
fn ribuan_transaksi_acak_tetap_seimbang() {
    let mut s = Shop::new();
    let mut seed = 7u64;
    let mut rnd = |n: u64| { seed = (seed * 1664525 + 1013904223) % 4294967296; (seed >> 16) % n };
    let mut accepted = 0;
    for _ in 0..4000 {
        let (q, p) = (rnd(9_000) as i64 + 1, rnd(90_000) as i64 + 1);
        let c = match rnd(8) {
            0 => buy(1, q, &format!("{p}.{}", rnd(9999)), "bank"),
            1 => buy(2, q * 3, &p.to_string(), "utang"),
            2 | 3 => sale(1, q, 65000, p % 5000),
            4 | 5 => sale(3, q, 19000, 0),
            6 => json!({ "type": "waste", "item_id": 1 + rnd(2), "qty": q, "memo": "acak" }),
            _ => json!({ "type": "opname", "item_id": 1 + rnd(2), "actual": q }),
        };
        accepted += s.send("2026-03-01", c).is_ok() as u32;
    }
    assert!(accepted > 1000, "hanya {accepted} yang diterima");
    let v = s.verify(|_| {});
    assert!(v.ok, "{}", serde_json::to_string(&v.checks).unwrap());
}

#[test]
fn demo_lolos_pemeriksaan_untuk_berbagai_tanggal() {
    for today in ["2026-12-23", "2026-12-01", "2027-01-31", "2028-02-29"] {
        let b = demo::make(today, true);
        let stock: BTreeMap<String, Value> = b.items.iter().map(|i| (i.id.to_string(), json!([i.name, i.qty, i.value]))).collect();
        let text = std::iter::once(json!({ "stock": stock }).to_string()).chain(b.entries.iter().map(|e| serde_json::to_string(e).unwrap())).collect::<Vec<_>>().join("\n");
        assert!(verify::run(text.as_bytes()).unwrap().ok, "{today}");
    }
}

#[test]
fn uji_terburuk_menghitung_kapan_kas_habis() {
    let unit = |biz: &str, revenue, hpp| project::Unit { biz: biz.into(), revenue, hpp };
    let base = project::Base { months: vec![], units: vec![unit("edu", 10, 5), unit("nasi", 10, 5), unit("booth", 10, 5)].into_iter().map(|mut u| { u.revenue *= 1_000_000; u.hpp *= 1_000_000; u }).collect(),
        rent: 6_000_000, other: 0, fixed: 18_000_000, depreciation: 0, cash: 20_000_000, debt: 5_000_000, deposit: 6_000_000, stock: 0, food: 1_000_000, transit: 0 };
    let r = serde_json::to_value(project::stress(&base, 6, "2026-07")).unwrap();
    let get = |k: &str| r.as_array().unwrap().iter().find(|x| x["key"] == k).unwrap().clone();
    // Normal: 15 + 6 - 18 = +3 jt per bulan. Tutup total: 6 - 18 = -12 jt selama 2 bulan.
    assert_eq!(get("tutup")["rows"][1]["cash"], -4_000_000);
    assert_eq!((get("tutup")["broke"].clone(), get("tutup")["need"].clone()), (json!("2026-08"), json!(4_000_000)));
    assert_eq!(get("sepi")["impact"], -22_500_000);
    assert_eq!(get("penyewa")["rows"][0]["cash"], 20_000_000 - 3_000_000 - 6_000_000);
}

#[test]
fn uang_dihitung_tanpa_pecahan() {
    use money::Fixed;
    assert_eq!(Fixed::total(1_500, Fixed::parse("19000").unwrap(), Fixed::ONE), Ok(28_500));
    assert_eq!(Fixed::total(3_000, Fixed::parse("0,1").unwrap(), Fixed::parse("2280.5").unwrap()), Ok(684));
    for bad in ["", "abc", "-5", "1.23456", "1e9", "9999999999999"] { assert_eq!(Fixed::parse(bad), None, "{bad}"); }
    assert_eq!((money::rp(-1_234_567), money::qty(1_500)), ("-Rp 1.234.567".into(), "1,5".into()));
}
