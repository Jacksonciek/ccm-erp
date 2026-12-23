//! Hitungan uang dan jumlah barang memakai bilangan bulat, bukan pecahan (f64),
//! supaya tidak ada selisih satu rupiah akibat pembulatan komputer.
//!
//! - rupiah : i64, rupiah bulat
//! - qty    : i64, seperseribu satuan (1.500 = 1,5 kg)
//! - Fixed  : i64, empat angka di belakang koma, untuk kurs dan harga mata uang asing

use serde::{de::Error, Deserialize, Deserializer};

pub const QTY: i64 = 1_000;
const SCALE: i64 = 10_000;
const LIMIT: i128 = 10_000_000_000_000; // Rp 10 triliun

/// Pembagian dengan pembulatan ke bilangan terdekat (setengah ke atas).
pub fn div_round(a: i128, b: i128) -> i128 {
    (2 * a + b).div_euclid(2 * b)
}

/// value * part / whole, dibulatkan.
pub fn share(value: i64, part: i64, whole: i64) -> i64 {
    div_round(value as i128 * part as i128, whole as i128) as i64
}

pub fn limit(v: i128) -> Result<i64, String> {
    if v.abs() > LIMIT {
        return Err("Angkanya terlalu besar. Periksa kembali jumlah nolnya.".into());
    }
    Ok(v as i64)
}

/// 1234567 -> "Rp 1.234.567"
pub fn rp(n: i64) -> String {
    let digits = n.unsigned_abs().to_string();
    let mut out = String::new();
    for (i, ch) in digits.chars().enumerate() {
        if i > 0 && (digits.len() - i).is_multiple_of(3) {
            out.push('.');
        }
        out.push(ch);
    }
    format!("{}Rp {}", if n < 0 { "-" } else { "" }, out)
}

/// 1500 -> "1,5"
pub fn qty(n: i64) -> String {
    let (a, b) = (n.abs() / QTY, n.abs() % QTY);
    let sign = if n < 0 { "-" } else { "" };
    if b == 0 {
        format!("{sign}{a}")
    } else {
        format!("{sign}{a},{}", format!("{b:03}").trim_end_matches('0'))
    }
}

#[derive(Clone, Copy, Debug, PartialEq)]
pub struct Fixed(pub i64);

impl Fixed {
    pub const ONE: Fixed = Fixed(SCALE);

    pub fn parse(s: &str) -> Option<Fixed> {
        let s = s.trim().replace(',', ".");
        let (whole, frac) = s.split_once('.').unwrap_or((&s, ""));
        if whole.is_empty() || whole.len() > 12 || frac.len() > 4 || !(whole.to_string() + frac).bytes().all(|c| c.is_ascii_digit()) {
            return None;
        }
        Some(Fixed(whole.parse::<i64>().ok()? * SCALE + format!("{frac:0<4}").parse::<i64>().ok()?))
    }

    /// jumlah × harga × kurs, dalam rupiah bulat
    pub fn total(qty: i64, price: Fixed, rate: Fixed) -> Result<i64, String> {
        let raw = (qty as i128).checked_mul(price.0 as i128).and_then(|v| v.checked_mul(rate.0 as i128));
        let raw = raw.ok_or("Angkanya terlalu besar.")?;
        limit(div_round(raw, QTY as i128 * SCALE as i128 * SCALE as i128))
    }
}

impl<'de> Deserialize<'de> for Fixed {
    fn deserialize<D: Deserializer<'de>>(d: D) -> Result<Self, D::Error> {
        let v = serde_json::Value::deserialize(d)?;
        let text = v.as_str().map(str::to_owned).unwrap_or_else(|| v.to_string());
        Fixed::parse(&text).ok_or_else(|| D::Error::custom("Harga atau kurs tidak valid (maksimal 4 angka di belakang koma)."))
    }
}
