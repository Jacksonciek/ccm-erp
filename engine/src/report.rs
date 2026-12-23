//! Laporan dari ringkasan per bulan. Database menjumlahkan baris jurnal per (bulan, akun, usaha),
//! sehingga laporan tetap ringan walau transaksinya sudah ratusan ribu.

use crate::chart::{self, *};
use crate::dates::{add_months, month_len};
use crate::money::div_round;
use crate::project::{self, Base, Unit};
use serde::{Deserialize, Serialize};
use std::collections::BTreeMap;

#[derive(Deserialize)]
pub struct Input {
    pub today: String,
    /// Bulan awal dan akhir laporan, YYYY-MM.
    pub from: String,
    pub to: String,
    /// (bulan, akun, usaha, debit, kredit)
    pub rows: Vec<(String, String, String, i64, i64)>,
    /// (bulan, kelompok, label, perubahan kas)
    #[serde(default)]
    pub flows: Vec<(String, String, String, i64)>,
    /// Total sewa per bulan dari penyewa yang masih aktif.
    #[serde(default)]
    pub rent: i64,
}

#[derive(Serialize, Default, Clone)]
pub struct Income {
    pub acc: BTreeMap<String, i64>,
    pub revenue: i64,
    pub hpp: i64,
    pub gross: i64,
    pub beban: i64,
    pub net: i64,
}

impl Input {
    /// Saldo tiap akun pada sisi normalnya.
    fn balances(&self, from: &str, to: &str, biz: Option<&str>) -> BTreeMap<String, i64> {
        let mut out = BTreeMap::new();
        for (ym, acc, b, d, c) in &self.rows {
            if ym.as_str() < from || ym.as_str() > to || biz.is_some_and(|x| x != b) {
                continue;
            }
            let sign = if chart::account(acc).is_some_and(|a| a.2.debit_normal()) { 1 } else { -1 };
            *out.entry(acc.clone()).or_insert(0) += sign * (d - c);
        }
        out
    }

    pub fn income(&self, from: &str, to: &str, biz: Option<&str>) -> Income {
        let acc = self.balances(from, to, biz);
        let t = |ty| total(&acc, ty);
        let (revenue, hpp, beban) = (t(Type::Pendapatan), t(Type::Hpp), t(Type::Beban));
        Income { revenue, hpp, beban, gross: revenue - hpp, net: revenue - hpp - beban, acc }
    }

    fn months(&self) -> Vec<String> {
        let mut m: Vec<String> = self.rows.iter().map(|r| r.0.clone()).collect();
        m.sort();
        m.dedup();
        m
    }

    /// Dasar proyeksi: rata-rata sampai 3 bulan penuh terakhir. Bila belum ada bulan penuh,
    /// bulan berjalan dihitung penuh secara proporsional per hari.
    pub fn baseline(&self) -> Base {
        let ym = &self.today[..7];
        let mut full: Vec<String> = self.months().into_iter().filter(|m| m.as_str() < ym).collect();
        full.drain(..full.len().saturating_sub(3));
        let (from, to, num, den) = match (full.first(), full.last()) {
            (Some(a), Some(b)) => (a.clone(), b.clone(), 1, full.len() as i128),
            _ => (ym.to_string(), ym.to_string(), month_len(ym) as i128, self.today[8..].parse().unwrap_or(1)),
        };
        // Bulan kosong di tengah tidak ikut menambah penyebut.
        let bal = self.balances(&from, &to, None);
        let avg = |code: &str| div_round(bal.get(code).copied().unwrap_or(0) as i128 * num, den) as i64;
        let sales = ["4-1000", "4-2000", "4-3000"];
        let units = ["edu", "nasi", "booth"].map(|b| Unit { biz: b.into(), revenue: avg(chart::sales(b)), hpp: avg(chart::cogs(b)) }).to_vec();
        let other: i64 = ACCOUNTS.iter().filter(|a| a.2 == Type::Pendapatan && a.0 != SEWA && !sales.contains(&a.0)).map(|a| avg(a.0)).sum();
        let now = self.balances("", ym, None);
        let get = |code: &str| now.get(code).copied().unwrap_or(0);
        Base {
            months: full,
            units,
            rent: self.rent,
            other,
            fixed: ACCOUNTS.iter().filter(|a| a.2 == Type::Beban).map(|a| avg(a.0)).sum(),
            depreciation: avg("6-5000"),
            cash: get(KAS) + get(BANK),
            debt: get(UTANG),
            deposit: get(DEPOSIT),
            stock: get("1-1400"),
            food: get("1-1410") + get("1-1420"),
            transit: get(PERJALANAN),
        }
    }
}

fn total(acc: &BTreeMap<String, i64>, ty: Type) -> i64 {
    ACCOUNTS.iter().filter(|a| a.2 == ty).filter_map(|a| acc.get(a.0)).sum()
}

#[derive(Serialize)]
struct Sheet {
    acc: BTreeMap<String, i64>,
    assets: i64,
    liabilities: i64,
    equity: i64,
    retained: i64,
    current: i64,
    diff: i64,
}

#[derive(Serialize)]
struct Trial {
    code: String,
    open: i64,
    d: i64,
    c: i64,
    close: i64,
}

#[derive(Serialize)]
struct Flow {
    open: i64,
    net: i64,
    close: i64,
    sections: BTreeMap<String, BTreeMap<String, i64>>,
}

#[derive(Serialize)]
struct Month {
    ym: String,
    revenue: i64,
    hpp: i64,
    beban: i64,
    net: i64,
}

#[derive(Serialize)]
pub struct Output {
    income: Income,
    units: BTreeMap<String, Income>,
    sheet: Sheet,
    trial: Vec<Trial>,
    cashflow: Flow,
    months: Vec<Month>,
    /// Perkiraan sampai akhir bulan berjalan, dan dua bulan sesudahnya.
    estimate: Month,
    next: Vec<project::Row>,
    base: Base,
}

fn sheet(i: &Input, to: &str) -> Sheet {
    let acc = i.balances("", to, None);
    let current = i.income(&format!("{}-01", &to[..4]), to, None).net;
    let retained = i.income("", to, None).net - current;
    let (assets, liabilities) = (total(&acc, Type::Aset), total(&acc, Type::Kewajiban));
    let equity = total(&acc, Type::Modal) + retained + current;
    Sheet { assets, liabilities, equity, retained, current, diff: assets - liabilities - equity, acc }
}

/// Penjualan mengikuti laju harian (minggu pertama memakai rata-rata dasar); sewa dan biaya
/// yang belum dicatat diisi dari rata-rata, supaya laba tidak tampak terlalu besar di tengah bulan.
fn estimate(i: &Input, base: &Base) -> Month {
    let ym = &i.today[..7];
    let day: i128 = i.today[8..].parse().unwrap_or(1);
    let now = i.income(ym, ym, None);
    let sold: i64 = ["4-1000", "4-2000", "4-3000"].iter().filter_map(|a| now.acc.get(*a)).sum();
    let scale = |v: i64| div_round(v as i128 * month_len(ym) as i128, day) as i64;
    let (sales, hpp) = if day < 7 { (base.sales(), base.hpp()) } else { (scale(sold), scale(now.hpp)) };
    let revenue = sales + (now.revenue - sold).max(base.rent + base.other);
    let beban = now.beban.max(base.fixed);
    Month { ym: ym.into(), revenue, hpp, beban, net: revenue - hpp - beban }
}

pub fn run(i: &Input) -> Output {
    let base = i.baseline();
    let mut trial: BTreeMap<&str, Trial> = BTreeMap::new();
    for (ym, acc, _, d, c) in &i.rows {
        if ym > &i.to {
            continue;
        }
        let t = trial.entry(acc).or_insert(Trial { code: acc.clone(), open: 0, d: 0, c: 0, close: 0 });
        if ym < &i.from { t.open += d - c } else { t.d += d; t.c += c }
        t.close += d - c;
    }
    let mut flow = Flow { open: 0, net: 0, close: 0, sections: BTreeMap::new() };
    for (ym, section, label, v) in &i.flows {
        if ym > &i.to {
            continue;
        }
        flow.close += v;
        if ym < &i.from { flow.open += v } else {
            flow.net += v;
            *flow.sections.entry(section.clone()).or_default().entry(label.clone()).or_default() += v;
        }
    }
    let ym = &i.today[..7];
    Output {
        income: i.income(&i.from, &i.to, None),
        units: UNITS.iter().map(|u| (u.to_string(), i.income(&i.from, &i.to, Some(u)))).collect(),
        sheet: sheet(i, &i.to),
        trial: trial.into_values().collect(),
        cashflow: flow,
        months: i.months().into_iter().map(|m| { let r = i.income(&m, &m, None); Month { ym: m, revenue: r.revenue, hpp: r.hpp, beban: r.beban, net: r.net } }).collect(),
        estimate: estimate(i, &base),
        next: project::project(&base, &project::Params::default(), 2, &add_months(ym, 1)).rows,
        base,
    }
}
