//! Membandingkan buku yang dibuat mesin Rust dengan angka dari versi JavaScript lama.

use ccm_engine::{demo, project, report};
use serde_json::Value;
use std::collections::BTreeMap;

fn close(a: i64, b: &Value, tolerance: i64, what: &str) {
    let b = b.as_f64().unwrap() as i64;
    assert!((a - b).abs() <= tolerance, "{what}: Rust {a}, JavaScript {b}");
}

#[test]
fn sama_dengan_versi_lama() {
    let golden: Value = serde_json::from_str(include_str!("golden.json")).unwrap();
    for (today, g) in golden.as_object().unwrap() {
        let book = demo::make(today, false);
        assert_eq!(book.entries.len() as u64, g["entries"].as_u64().unwrap(), "jumlah transaksi {today}");

        let mut bal: BTreeMap<String, i64> = BTreeMap::new();
        let mut rows: BTreeMap<(String, String, String), (i64, i64)> = BTreeMap::new();
        for s in &book.entries {
            for l in &s.entry.lines {
                *bal.entry(format!("{}|{}", l.acc, l.biz)).or_default() += l.d - l.c;
                let r = rows.entry((s.entry.date[..7].into(), l.acc.clone(), l.biz.clone())).or_default();
                r.0 += l.d;
                r.1 += l.c;
            }
        }
        for (k, v) in g["balances"].as_object().unwrap() {
            close(bal.get(k).copied().unwrap_or(0), v, 5, &format!("{today} saldo {k}"));
        }
        for (sku, v) in g["stock"].as_object().unwrap() {
            let it = book.items.iter().find(|i| &i.sku == sku).unwrap();
            close(it.qty, &v[0], 0, &format!("{today} jumlah {sku}"));
            close(it.value, &v[1], 5, &format!("{today} nilai {sku}"));
        }

        let input = report::Input {
            today: today.clone(), from: today[..7].into(), to: today[..7].into(), flows: vec![], rent: 6_000_000,
            rows: rows.into_iter().map(|((a, b, c), (d, e))| (a, b, c, d, e)).collect(),
        };
        let out = serde_json::to_value(report::run(&input)).unwrap();
        assert_eq!(out["sheet"]["diff"], 0);
        for k in ["assets", "liabilities", "equity", "retained", "current"] {
            close(out["sheet"][k].as_i64().unwrap(), &g["sheet"][k], 5, &format!("{today} neraca {k}"));
        }
        for k in ["revenue", "hpp", "beban", "net"] {
            close(out["estimate"][k].as_i64().unwrap(), &g["estimate"][k], 10, &format!("{today} perkiraan {k}"));
        }
        let base = input.baseline();
        for (key, _, p) in project::SCENARIOS {
            let r = project::project(&base, &p, 6, &ccm_engine::dates::add_months(&today[..7], 1));
            for i in 0..6 {
                close(r.rows[i].net, &g["scenarios"][key]["net"][i], 20, &format!("{today} proyeksi {key} laba {i}"));
                close(r.rows[i].cash, &g["scenarios"][key]["cash"][i], 100, &format!("{today} proyeksi {key} kas {i}"));
            }
        }
    }
}
