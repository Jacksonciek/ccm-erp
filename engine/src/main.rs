//! ccm-engine <perintah> < masukan.json > keluaran.json
//!
//! Kode keluar 0 = berhasil, 1 = ditolak aturan pembukuan (alasannya di stdout),
//! 2 = kesalahan teknis (alasannya di stderr). Tidak pernah menyentuh database.

use ccm_engine::{book, chart, commands, dates, demo, project, report, verify};
use serde::{de::DeserializeOwned, Deserialize, Serialize};
use serde_json::json;
use std::io::{self, BufWriter, Write};
use std::process::ExitCode;

#[derive(Deserialize)]
struct Post {
    state: book::State,
    request: commands::Request,
    /// Nomor dan sidik jari transaksi terakhir di database.
    last_id: u64,
    last_hash: String,
}

fn read<T: DeserializeOwned>() -> Result<T, Failure> {
    serde_json::from_reader(io::stdin().lock()).map_err(|e| Failure::Broken(format!("Masukan tidak terbaca: {e}")))
}

fn write<T: Serialize>(v: &T) -> Result<(), Failure> {
    let mut out = BufWriter::new(io::stdout().lock());
    serde_json::to_writer(&mut out, v).map_err(|e| Failure::Broken(e.to_string()))?;
    out.flush().map_err(|e| Failure::Broken(e.to_string()))
}

enum Failure {
    Refused(String),
    Broken(String),
}

fn post() -> Result<(), Failure> {
    let p: Post = read()?;
    let mut entry = commands::build(&p.state, &p.request).map_err(Failure::Refused)?;
    entry.id = p.last_id + 1;
    let stock = p.state.check(&entry).map_err(Failure::Refused)?;
    let (section, label) = entry.flow();
    write(&json!({ "entry": entry, "hash": entry.hash(&p.last_hash), "stock": stock, "flow": { "section": section, "label": label, "cash": entry.cash_delta() } }))
}

fn run(args: &[String]) -> Result<(), Failure> {
    match args.first().map(String::as_str) {
        Some("post") => post(),
        Some("report") => {
            let i: report::Input = read()?;
            if dates::parse(&i.today).is_none() || !dates::valid_month(&i.to) {
                return Err(Failure::Broken("Periode laporan tidak valid.".into()));
            }
            write(&report::run(&i))
        }
        Some("project") => {
            let i: project::Input = read()?;
            if !dates::valid_month(&i.start) {
                return Err(Failure::Broken("Bulan awal tidak valid.".into()));
            }
            write(&project::run(&i))
        }
        Some("verify") => write(&verify::run(io::stdin().lock()).map_err(Failure::Broken)?),
        Some("chart") => write(&json!({
            "accounts": chart::ACCOUNTS.iter().map(|a| json!({ "code": a.0, "name": a.1, "type": a.2 })).collect::<Vec<_>>(),
            "kinds": chart::KINDS.iter().map(|k| (k.0, json!({ "name": k.1, "prefix": k.2 }))).collect::<std::collections::BTreeMap<_, _>>(),
            "templates": chart::TEMPLATES.iter().map(|t| json!({ "key": t.0, "name": t.1, "d": t.2, "c": t.3 })).collect::<Vec<_>>(),
        })),
        Some("demo") => {
            let today = args.get(1).filter(|d| dates::parse(d).is_some()).ok_or(Failure::Broken("Tanggal demo tidak valid.".into()))?;
            let book = demo::make(today, true);
            let flows: Vec<_> = book.entries.iter().map(|s| { let (section, label) = s.entry.flow(); json!({ "section": section, "label": label, "cash": s.entry.cash_delta() }) }).collect();
            write(&json!({ "book": book, "flows": flows }))
        }
        _ => Err(Failure::Broken("Perintah: post, report, project, verify, chart, demo".into())),
    }
}

fn main() -> ExitCode {
    let args: Vec<String> = std::env::args().skip(1).collect();
    match run(&args) {
        Ok(()) => ExitCode::SUCCESS,
        Err(Failure::Refused(why)) => {
            println!("{}", json!({ "error": why }));
            ExitCode::from(1)
        }
        Err(Failure::Broken(why)) => {
            eprintln!("{why}");
            ExitCode::from(2)
        }
    }
}
