//! Membaca seluruh buku dari awal dan menghitung ulang semuanya, termasuk rantai sidik jari.
//! Entri dibaca satu per satu supaya memori tetap kecil walau bukunya besar.

use crate::book::Entry;
use crate::chart::{self, *};
use crate::money::rp;
use serde::{Deserialize, Serialize};
use std::collections::BTreeMap;
use std::io::BufRead;

#[derive(Deserialize)]
struct Header {
    /// Stok yang tersimpan di tabel barang: id → (nama, jumlah, nilai)
    stock: BTreeMap<u64, (String, i64, i64)>,
}

#[derive(Deserialize)]
struct Stored {
    #[serde(flatten)]
    entry: Entry,
    hash: String,
}

#[derive(Serialize)]
pub struct Check {
    label: &'static str,
    ok: bool,
    detail: String,
}

#[derive(Serialize)]
pub struct Output {
    pub ok: bool,
    pub count: u64,
    pub last_hash: String,
    pub checks: Vec<Check>,
}

pub fn run(mut input: impl BufRead) -> Result<Output, String> {
    let mut buf = String::new();
    input.read_line(&mut buf).map_err(|e| e.to_string())?;
    let head: Header = serde_json::from_str(&buf).map_err(|e| format!("Data pemeriksaan rusak: {e}"))?;

    let (mut debit, mut credit, mut count) = (0i128, 0i128, 0u64);
    let mut unbalanced = vec![];
    let mut broken: Option<u64> = None;
    let mut prev = String::new();
    let mut acc: BTreeMap<String, i128> = BTreeMap::new();
    let mut refs: BTreeMap<String, i128> = BTreeMap::new();
    let mut stock: BTreeMap<u64, (i64, i64)> = BTreeMap::new();

    for line in input.lines() {
        let line = line.map_err(|e| e.to_string())?;
        if line.trim().is_empty() {
            continue;
        }
        let s: Stored = serde_json::from_str(&line).map_err(|e| format!("Transaksi ke-{} tidak terbaca: {e}", count + 1))?;
        count += 1;
        if broken.is_none() && (s.entry.id != count || s.entry.hash(&prev) != s.hash) {
            broken = Some(count);
        }
        prev = s.hash;
        let (mut d, mut c) = (0i128, 0i128);
        for l in &s.entry.lines {
            d += l.d as i128;
            c += l.c as i128;
            let v = (l.d - l.c) as i128;
            *acc.entry(l.acc.clone()).or_default() += v;
            if l.reference.is_some() {
                *refs.entry(l.acc.clone()).or_default() += v;
            }
        }
        if d != c {
            unbalanced.push(s.entry.id);
        }
        debit += d;
        credit += c;
        for m in &s.entry.moves {
            let x = stock.entry(m.item_id).or_default();
            x.0 += m.qty;
            x.1 += m.value;
        }
    }

    let sum = |f: &dyn Fn(Type) -> bool| acc.iter().filter(|(a, _)| chart::account(a).is_some_and(|x| f(x.2))).map(|(_, v)| *v).sum::<i128>();
    let assets = sum(&|t| t == Type::Aset);
    let rest = -sum(&|t| t != Type::Aset);
    let inv: i128 = acc.iter().filter(|(a, _)| chart::is_inventory(a)).map(|(_, v)| *v).sum();
    let cards: i128 = stock.values().map(|s| s.1 as i128).sum();
    let wrong: Vec<&str> = head.stock.iter().filter(|(id, s)| stock.get(id).copied().unwrap_or_default() != (s.1, s.2)).map(|(_, s)| s.0.as_str()).collect();
    let money = |v: i128| rp(v as i64);
    let pair = |a: i128, b: i128| if a == b { money(a) } else { format!("{} dan {}", money(a), money(b)) };

    let mut checks = vec![
        Check { label: "Total debit = total kredit", ok: debit == credit && unbalanced.is_empty(), detail: if unbalanced.is_empty() { pair(debit, credit) } else { format!("Transaksi timpang: {unbalanced:?}") } },
        Check { label: "Aset = kewajiban + modal", ok: assets == rest, detail: pair(assets, rest) },
        Check { label: "Kartu stok = akun persediaan", ok: cards == inv, detail: pair(cards, inv) },
        Check { label: "Jumlah stok tersimpan = hasil hitung ulang", ok: wrong.is_empty(), detail: if wrong.is_empty() { format!("{} barang cocok", head.stock.len()) } else { format!("Berbeda: {}", wrong.join(", ")) } },
    ];
    for (label, code) in [("Daftar piutang = akun piutang", PIUTANG), ("Daftar utang = akun utang usaha", UTANG), ("Daftar deposit = akun deposit", DEPOSIT), ("Daftar kiriman = barang dalam perjalanan", PERJALANAN)] {
        let (a, b) = (refs.get(code).copied().unwrap_or(0).abs(), acc.get(code).copied().unwrap_or(0).abs());
        checks.push(Check { label, ok: a == b, detail: pair(a, b) });
    }
    checks.push(Check {
        label: "Catatan lama tidak pernah diubah",
        ok: broken.is_none(),
        detail: broken.map_or(format!("{count} transaksi utuh"), |n| format!("Rantai putus mulai transaksi ke-{n}")),
    });
    Ok(Output { ok: checks.iter().all(|c| c.ok), count, last_hash: prev, checks })
}
