//! Tanggal sebagai teks YYYY-MM-DD: bisa langsung dibandingkan dan disimpan di database.

pub fn parse(d: &str) -> Option<(i32, u32, u32)> {
    let b = d.as_bytes();
    if b.len() != 10 || b[4] != b'-' || b[7] != b'-' {
        return None;
    }
    let (y, m, day) = (d.get(..4)?.parse().ok()?, d.get(5..7)?.parse().ok()?, d.get(8..)?.parse().ok()?);
    ((1..=12).contains(&m) && day >= 1 && day <= days_in_month(y, m)).then_some((y, m, day))
}

pub fn days_in_month(y: i32, m: u32) -> u32 {
    match m {
        2 if (y % 4 == 0 && y % 100 != 0) || y % 400 == 0 => 29,
        2 => 28,
        4 | 6 | 9 | 11 => 30,
        _ => 31,
    }
}

pub fn valid_month(ym: &str) -> bool {
    parse(&format!("{ym}-01")).is_some()
}

/// add_months("2026-12", 1) = "2027-01"
pub fn add_months(ym: &str, n: i32) -> String {
    let (y, m, _) = parse(&format!("{ym}-01")).expect("bulan sudah divalidasi");
    let k = y * 12 + m as i32 - 1 + n;
    format!("{:04}-{:02}", k.div_euclid(12), k.rem_euclid(12) + 1)
}

pub fn month_len(ym: &str) -> u32 {
    let (y, m, _) = parse(&format!("{ym}-01")).expect("bulan sudah divalidasi");
    days_in_month(y, m)
}

/// 0 = Minggu … 6 = Sabtu
pub fn weekday(d: &str) -> u32 {
    let (y, m, day) = parse(d).expect("tanggal sudah divalidasi");
    let t = [0, 3, 2, 5, 0, 3, 5, 1, 4, 6, 2, 4];
    let y = if m < 3 { y - 1 } else { y };
    ((y + y / 4 - y / 100 + y / 400 + t[m as usize - 1] + day as i32) % 7) as u32
}
