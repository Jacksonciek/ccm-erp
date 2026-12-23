//! Proyeksi dan uji skenario terburuk. Di sini boleh memakai pecahan (f64) karena hasilnya
//! perkiraan; pembukuan tetap memakai bilangan bulat.

use crate::dates::add_months;
use serde::{Deserialize, Serialize};

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Unit {
    pub biz: String,
    pub revenue: i64,
    pub hpp: i64,
}

#[derive(Clone, Debug, Deserialize, Serialize)]
pub struct Base {
    pub months: Vec<String>,
    pub units: Vec<Unit>,
    pub rent: i64,
    /// Pendapatan lain dikurangi retur dan potongan.
    pub other: i64,
    pub fixed: i64,
    pub depreciation: i64,
    pub cash: i64,
    pub debt: i64,
    pub deposit: i64,
    pub stock: i64,
    pub food: i64,
    pub transit: i64,
}
impl Base {
    pub fn sales(&self) -> i64 { self.units.iter().map(|u| u.revenue).sum() }
    pub fn hpp(&self) -> i64 { self.units.iter().map(|u| u.hpp).sum() }
}

/// Semua dalam persen: volume (omzet), growth (per bulan), cost (harga barang), fixed (biaya tetap).
#[derive(Clone, Copy, Debug, Default, Deserialize, Serialize)]
#[serde(default)]
pub struct Params {
    pub volume: f64,
    pub growth: f64,
    pub cost: f64,
    pub fixed: f64,
}

pub const SCENARIOS: [(&str, &str, Params); 3] = [
    ("pesimis", "Pesimis", Params { volume: -40.0, growth: -4.0, cost: 10.0, fixed: 0.0 }),
    ("dasar", "Dasar", Params { volume: 0.0, growth: 0.0, cost: 0.0, fixed: 0.0 }),
    ("optimis", "Optimis", Params { volume: 10.0, growth: 3.0, cost: 0.0, fixed: 0.0 }),
];

#[derive(Clone, Debug, Serialize)]
pub struct Row {
    pub ym: String,
    pub revenue: i64,
    pub hpp: i64,
    pub fixed: i64,
    pub net: i64,
    pub cash: i64,
}

#[derive(Serialize)]
pub struct Projection {
    pub rows: Vec<Row>,
    pub total: i64,
    pub margin: f64,
    pub bep: Option<i64>,
    pub safety: Option<f64>,
    pub first_loss: Option<String>,
    pub min_cash: i64,
}

fn pc(x: f64) -> f64 { 1.0 + x / 100.0 }
fn round(x: f64) -> i64 { (x + 0.5).floor() as i64 }

pub fn project(base: &Base, p: &Params, n: u32, start: &str) -> Projection {
    let (rent, fixed) = ((base.rent + base.other) as f64, base.fixed as f64 * pc(p.fixed));
    let (sales, hpp) = (base.sales() as f64 * pc(p.volume), base.hpp() as f64 * pc(p.volume) * pc(p.cost));
    let mut cash = base.cash as f64;
    let rows: Vec<Row> = (0..n).map(|i| {
        let k = pc(p.growth).powi(i as i32);
        let net = sales * k + rent - hpp * k - fixed;
        cash += net + base.depreciation as f64;
        Row { ym: add_months(start, i as i32), revenue: round(sales * k + rent), hpp: round(hpp * k), fixed: round(fixed), net: round(net), cash: round(cash) }
    }).collect();
    let margin = if sales > 0.0 { (sales - hpp) / sales } else { 0.0 };
    // Titik impas: penjualan yang laba kotornya pas menutup biaya tetap setelah dikurangi sewa masuk.
    let bep = (margin > 0.0).then(|| round((fixed - rent) / margin).max(0));
    Projection {
        total: rows.iter().map(|r| r.net).sum(),
        margin,
        safety: bep.filter(|_| sales > 0.0).map(|b| 1.0 - b as f64 / sales),
        bep,
        first_loss: rows.iter().find(|r| r.net < 0).map(|r| r.ym.clone()),
        min_cash: rows.iter().map(|r| r.cash).min().unwrap_or(base.cash),
        rows,
    }
}

/// Satu kejadian buruk. Persen berlaku selama `months` bulan pertama.
#[derive(Clone, Copy)]
struct Shock {
    key: &'static str,
    label: &'static str,
    what: &'static str,
    months: u32,
    sales: [f64; 3], // edu, nasi, booth
    cost: [f64; 3],
    rent: f64,
    /// Bagian aset yang hilang di bulan pertama: (bahan makanan, barang di perjalanan, stok mainan)
    lost: [f64; 3],
    /// Pemasok meminta semua utang dilunasi dan penyewa menarik deposit di bulan pertama.
    call_debt: bool,
    return_deposit: bool,
}

const CALM: Shock = Shock { key: "", label: "", what: "", months: 0, sales: [0.0; 3], cost: [0.0; 3], rent: 0.0, lost: [0.0; 3], call_debt: false, return_deposit: false };
const ALWAYS: u32 = 99;

const SHOCKS: [Shock; 8] = [
    Shock { key: "sepi", label: "Penjualan anjlok", what: "Penjualan semua usaha turun 50% selama 3 bulan.", months: 3, sales: [-50.0; 3], ..CALM },
    Shock { key: "penyewa", label: "Semua penyewa keluar", what: "Tidak ada pemasukan sewa lagi dan deposit harus dikembalikan.", months: ALWAYS, rent: -100.0, return_deposit: true, ..CALM },
    Shock { key: "bahan", label: "Harga bahan melonjak", what: "Harga bahan makanan dan minuman naik 30%, harga jual tidak berubah.", months: ALWAYS, cost: [0.0, 30.0, 30.0], ..CALM },
    Shock { key: "kurs", label: "Rupiah melemah", what: "Harga modal mainan naik 25%, harga jual tidak berubah.", months: ALWAYS, cost: [25.0, 0.0, 0.0], ..CALM },
    Shock { key: "impor", label: "Kiriman impor hilang", what: "Barang di perjalanan hilang tanpa ganti rugi dan penjualan mainan turun 60% selama 2 bulan.", months: 2, sales: [-60.0, 0.0, 0.0], lost: [0.0, 1.0, 0.0], ..CALM },
    Shock { key: "listrik", label: "Kulkas atau mesin rusak", what: "Semua stok bahan terbuang dan usaha makanan serta minuman tutup 1 bulan.", months: 1, sales: [0.0, -100.0, -100.0], lost: [1.0, 0.0, 0.0], ..CALM },
    Shock { key: "tutup", label: "Toko tutup total", what: "Banjir, renovasi, atau sakit: tidak ada penjualan 2 bulan, gaji dan biaya tetap berjalan.", months: 2, sales: [-100.0; 3], ..CALM },
    Shock { key: "gabungan", label: "Semua datang bersamaan", what: "Penjualan turun 50%, penyewa keluar, harga modal naik 25%, bahan terbuang, dan pemasok menagih semua utang.", months: ALWAYS, sales: [-50.0; 3], cost: [25.0; 3], rent: -100.0, lost: [1.0, 1.0, 0.0], call_debt: true, return_deposit: true },
];

#[derive(Serialize)]
pub struct Stress {
    key: &'static str,
    label: &'static str,
    what: &'static str,
    rows: Vec<Row>,
    /// Selisih laba dibanding keadaan normal selama jangka waktu yang sama.
    impact: i64,
    total: i64,
    min_cash: i64,
    /// Bulan pertama kas habis.
    broke: Option<String>,
    /// Tambahan uang yang diperlukan supaya kas tidak pernah minus.
    need: i64,
}

pub fn stress(base: &Base, n: u32, start: &str) -> Vec<Stress> {
    let normal: i64 = project(base, &Params::default(), n, start).total;
    SHOCKS.iter().map(|s| {
        let mut cash = base.cash as f64;
        let rows: Vec<Row> = (0..n).map(|i| {
            let hit = i < s.months;
            let on = |p: f64| if hit { pc(p) } else { 1.0 };
            let (mut sales, mut hpp) = (0.0, 0.0);
            for (k, u) in base.units.iter().enumerate() {
                sales += u.revenue as f64 * on(s.sales[k]);
                hpp += u.hpp as f64 * on(s.sales[k]) * on(s.cost[k]);
            }
            let revenue = sales + base.rent as f64 * on(s.rent) + base.other as f64;
            let first = |v: f64| if i == 0 { v } else { 0.0 };
            // Bahan yang terbuang harus dibeli lagi; kiriman yang hilang sudah telanjur dibayar.
            let (food, transit, stock) = (first(base.food as f64 * s.lost[0]), first(base.transit as f64 * s.lost[1]), first(base.stock as f64 * s.lost[2]));
            let net = revenue - hpp - base.fixed as f64 - food - transit - stock;
            cash += net + base.depreciation as f64 + transit;
            if s.call_debt { cash -= first(base.debt as f64) }
            if s.return_deposit { cash -= first(base.deposit as f64) }
            Row { ym: add_months(start, i as i32), revenue: round(revenue), hpp: round(hpp), fixed: base.fixed + round(food + transit + stock), net: round(net), cash: round(cash) }
        }).collect();
        let total = rows.iter().map(|r| r.net).sum();
        let min_cash = rows.iter().map(|r| r.cash).min().unwrap_or(base.cash);
        Stress {
            key: s.key, label: s.label, what: s.what, impact: total - normal, total, min_cash,
            broke: rows.iter().find(|r| r.cash < 0).map(|r| r.ym.clone()),
            need: (-min_cash).max(0),
            rows,
        }
    }).collect()
}

#[derive(Deserialize)]
pub struct Input {
    pub base: Base,
    pub params: Params,
    pub months: u32,
    pub start: String,
}

#[derive(Serialize)]
pub struct Output {
    pub chosen: Projection,
    pub scenarios: Vec<Named>,
    pub stress: Vec<Stress>,
    /// Berapa bulan bertahan bila tidak ada pemasukan sama sekali.
    pub runway: Option<f64>,
}
#[derive(Serialize)]
pub struct Named {
    pub key: &'static str,
    pub label: &'static str,
    pub params: Params,
    pub projection: Projection,
}

pub fn run(i: &Input) -> Output {
    let burn = i.base.fixed - i.base.depreciation;
    let n = i.months.clamp(1, 36);
    Output {
        chosen: project(&i.base, &i.params, n, &i.start),
        scenarios: SCENARIOS.iter().map(|(key, label, p)| Named { key, label, params: *p, projection: project(&i.base, p, n, &i.start) }).collect(),
        stress: stress(&i.base, n, &i.start),
        runway: (burn > 0).then(|| (i.base.cash.max(0) as f64 / burn as f64 * 10.0).floor() / 10.0),
    }
}
