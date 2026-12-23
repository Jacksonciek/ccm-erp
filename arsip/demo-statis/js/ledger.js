/* Mesin akuntansi. Murni perhitungan: tidak menyentuh DOM maupun penyimpanan.
 *
 * Satu-satunya sumber angka adalah `entries`. Tiap entri berisi baris jurnal
 * (debit/kredit) dan mutasi stok sekaligus, sehingga stok, piutang, utang, laba,
 * dan neraca selalu diturunkan dari catatan yang sama.
 *
 * Rupiah disimpan sebagai bilangan bulat. Persediaan: rata-rata bergerak, perpetual.
 */
(function (g) {
  'use strict';

  const UNITS = { edu: 'Edu Creative', nasi: 'Nasimura', booth: 'Boothcin', sewa: 'Sewa Tempat', umum: 'Umum' };

  const ACCOUNTS = [
    ['1-1100', 'Kas', 'aset'],
    ['1-1200', 'Bank & QRIS', 'aset'],
    ['1-1300', 'Piutang Sewa', 'aset'],
    ['1-1400', 'Persediaan Mainan', 'aset'],
    ['1-1410', 'Persediaan Bahan Nasimura', 'aset'],
    ['1-1420', 'Persediaan Bahan Boothcin', 'aset'],
    ['1-2100', 'Peralatan', 'aset'],
    ['1-2900', 'Akumulasi Penyusutan', 'aset'],
    ['2-1100', 'Utang Usaha', 'kewajiban'],
    ['2-2100', 'Utang Bank', 'kewajiban'],
    ['3-1000', 'Modal Pemilik', 'modal'],
    ['3-2000', 'Prive Pemilik', 'modal'],
    ['4-1000', 'Penjualan Mainan', 'pendapatan'],
    ['4-2000', 'Penjualan Makanan', 'pendapatan'],
    ['4-3000', 'Penjualan Minuman', 'pendapatan'],
    ['4-4000', 'Pendapatan Sewa', 'pendapatan'],
    ['4-9000', 'Pendapatan Lain-lain', 'pendapatan'],
    ['5-1000', 'HPP Mainan', 'hpp'],
    ['5-2000', 'HPP Makanan', 'hpp'],
    ['5-3000', 'HPP Minuman', 'hpp'],
    ['6-1000', 'Beban Gaji', 'beban'],
    ['6-2000', 'Beban Listrik & Air', 'beban'],
    ['6-3000', 'Beban Internet & Telepon', 'beban'],
    ['6-4000', 'Beban Pemasaran', 'beban'],
    ['6-5000', 'Beban Penyusutan', 'beban'],
    ['6-6000', 'Selisih Persediaan', 'beban'],
    ['6-7000', 'Beban Sewa Ruko', 'beban'],
    ['6-8000', 'Beban Perawatan & Kebersihan', 'beban'],
    ['6-9000', 'Beban Lain-lain', 'beban'],
  ].map(([code, name, type]) => ({ code, name, type }));

  const ACC = Object.fromEntries(ACCOUNTS.map(a => [a.code, a]));
  const CASH = ['1-1100', '1-1200'];
  const METHODS = { tunai: '1-1100', bank: '1-1200', utang: '2-1100' };
  const SALES = { edu: '4-1000', nasi: '4-2000', booth: '4-3000' };
  const COGS = { edu: '5-1000', nasi: '5-2000', booth: '5-3000' };
  const INVENTORY = { edu: '1-1400', nasi: '1-1410', booth: '1-1420' };
  const INVENTORY_CODES = Object.values(INVENTORY);

  const KINDS = {
    jual: 'Penjualan', beli: 'Pembelian stok', bayar: 'Pembayaran utang',
    sewa: 'Tagihan sewa', terima: 'Penerimaan sewa', gaji: 'Gaji karyawan',
    kas: 'Kas & biaya', opname: 'Stok opname', awal: 'Stok awal', manual: 'Jurnal manual',
  };

  /* Transaksi dua baris: debit satu akun, kredit satu akun. '$' = akun kas/bank yang dipilih. */
  const TEMPLATES = {
    listrik: ['Bayar listrik & air', '6-2000', '$'],
    internet: ['Bayar internet & telepon', '6-3000', '$'],
    promo: ['Bayar pemasaran', '6-4000', '$'],
    ruko: ['Bayar sewa ruko', '6-7000', '$'],
    rawat: ['Bayar perawatan & kebersihan', '6-8000', '$'],
    lain: ['Bayar biaya lain-lain', '6-9000', '$'],
    masuk: ['Terima pendapatan lain-lain', '$', '4-9000'],
    alat: ['Beli peralatan (aset)', '1-2100', '$'],
    susut: ['Catat penyusutan peralatan', '6-5000', '1-2900'],
    modal: ['Setor modal pemilik', '$', '3-1000'],
    prive: ['Ambil uang pribadi (prive)', '3-2000', '$'],
    setor: ['Setor kas ke bank', '1-1200', '1-1100'],
    tarik: ['Tarik kas dari bank', '1-1100', '1-1200'],
    pinjam: ['Terima pinjaman bank', '$', '2-2100'],
    cicil: ['Bayar pokok pinjaman bank', '2-2100', '$'],
  };

  const debitNormal = type => type === 'aset' || type === 'hpp' || type === 'beban';
  const r3 = n => Math.round(n * 1000) / 1000;
  const sum = (arr, f) => arr.reduce((t, x) => t + f(x), 0);
  const fail = msg => { throw new Error(msg); };

  function uid() {
    // crypto.randomUUID tidak tersedia di http://IP-lokal (saat dites lewat HP).
    const b = g.crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    const h = [...b].map(x => x.toString(16).padStart(2, '0')).join('');
    return [h.slice(0, 8), h.slice(8, 12), h.slice(12, 16), h.slice(16, 20), h.slice(20)].join('-');
  }

  /* ───────── tanggal (string YYYY-MM-DD, zona waktu lokal) ───────── */
  const pad = n => String(n).padStart(2, '0');
  const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const addMonths = (ym, n) => {
    const [y, m] = ym.split('-').map(Number);
    return iso(new Date(y, m - 1 + n, 1)).slice(0, 7);
  };
  const monthEnd = ym => {
    const [y, m] = ym.split('-').map(Number);
    return iso(new Date(y, m, 0));
  };

  /* ───────── buku ───────── */
  class Book {
    constructor({ items = [], contacts = [], entries = [] } = {}) {
      this.items = items;
      this.contacts = contacts;
      this.entries = [];
      this.stock = new Map(); // itemId -> {qty, value}
      entries.forEach(e => this.add(e));
    }

    item(id) { return this.items.find(i => i.id === id); }
    contact(id) { return this.contacts.find(c => c.id === id); }
    stockOf(id) { return this.stock.get(id) || { qty: 0, value: 0 }; }
    avgCost(id) { const s = this.stockOf(id); return s.qty ? s.value / s.qty : 0; }
    reversedIds() { return new Set(this.entries.filter(e => e.reversalOf).map(e => e.reversalOf)); }

    /* Melempar error bila entri tidak sah. Tidak ada jalan lain untuk masuk ke buku. */
    check(e) {
      if (!/^\d{4}-\d\d-\d\d$/.test(e.date || '')) fail('Tanggal belum diisi.');
      if (e.lines.length < 2) fail('Jurnal minimal terdiri dari dua baris.');
      for (const l of e.lines) {
        if (!ACC[l.acc]) fail(`Akun ${l.acc} tidak dikenal.`);
        if (!Number.isSafeInteger(l.d) || !Number.isSafeInteger(l.c) || l.d < 0 || l.c < 0 || (l.d > 0) === (l.c > 0))
          fail('Tiap baris harus berisi debit atau kredit, dalam rupiah bulat.');
      }
      const d = sum(e.lines, l => l.d), c = sum(e.lines, l => l.c);
      if (d !== c) fail(`Debit dan kredit belum sama. Selisih Rp ${Math.abs(d - c).toLocaleString('id-ID')}.`);

      const after = new Map();
      const perAcc = Object.fromEntries(INVENTORY_CODES.map(k => [k, 0]));
      for (const m of e.moves) {
        const it = this.item(m.itemId) || fail('Barang tidak ditemukan.');
        const s = after.get(m.itemId) || this.stockOf(m.itemId);
        after.set(m.itemId, { qty: r3(s.qty + m.qty), value: s.value + m.value });
        perAcc[INVENTORY[it.biz]] += m.value;
      }
      for (const [id, s] of after) {
        if (s.qty < 0) fail(`Stok ${this.item(id).name} tidak cukup (kurang ${r3(-s.qty)} ${this.item(id).uom}).`);
        if (s.value < 0 || (s.qty === 0 && s.value !== 0))
          fail(`Stok ${this.item(id).name} dari transaksi ini sudah terpakai. Gunakan stok opname untuk koreksi.`);
      }
      for (const l of e.lines) if (l.acc in perAcc) perAcc[l.acc] -= l.d - l.c;
      if (Object.values(perAcc).some(v => v !== 0))
        fail('Akun persediaan hanya bisa berubah lewat pembelian, penjualan, atau stok opname.');
      return after;
    }

    add(e) {
      for (const [id, s] of this.check(e)) this.stock.set(id, s);
      this.entries.push(e);
      return e;
    }

    /* ───────── pembuat entri ───────── */

    /* cart: [{itemId, qty, price}] ; bankPart: rupiah yang dibayar non-tunai (default 0 = semua tunai) */
    sale({ date, cart, method = 'tunai', bankPart, memo }) {
      if (!cart.length) fail('Keranjang masih kosong.');
      const temp = new Map(), rev = {}, cogs = {}, inv = {}, moves = new Map();
      const take = (id, qty, biz) => {
        const it = this.item(id), s = temp.get(id) || { ...this.stockOf(id) };
        qty = r3(qty);
        if (qty > s.qty) fail(`Stok ${it.name} tidak cukup. Tersisa ${s.qty} ${it.uom}, perlu ${qty} ${it.uom}.`);
        const value = qty === s.qty ? s.value : Math.min(s.value, Math.round(s.value * qty / s.qty));
        temp.set(id, { qty: r3(s.qty - qty), value: s.value - value });
        const mv = moves.get(id) || { itemId: id, qty: 0, value: 0 };
        mv.qty = r3(mv.qty - qty); mv.value -= value;
        moves.set(id, mv);
        cogs[biz] = (cogs[biz] || 0) + value;
        inv[it.biz] = (inv[it.biz] || 0) + value;
      };
      for (const c of cart) {
        const it = this.item(c.itemId);
        if (!(c.qty > 0)) fail(`Jumlah ${it.name} harus lebih dari 0.`);
        rev[it.biz] = (rev[it.biz] || 0) + Math.round(c.qty * c.price);
        if (it.kind === 'menu') it.recipe.forEach(r => take(r.itemId, r.qty * c.qty, it.biz));
        else take(it.id, c.qty, it.biz);
      }
      const total = sum(Object.values(rev), v => v);
      const bank = method === 'bank' ? total : Math.min(total, bankPart || 0);
      const lines = [];
      if (total - bank) lines.push(dr('1-1100', total - bank));
      if (bank) lines.push(dr('1-1200', bank));
      for (const b in rev) if (rev[b]) lines.push(cr(SALES[b], rev[b], b));
      for (const b in cogs) if (cogs[b]) lines.push(dr(COGS[b], cogs[b], b));
      for (const b in inv) if (inv[b]) lines.push(cr(INVENTORY[b], inv[b], b));
      return entry('jual', date, memo || 'Penjualan', lines, { moves: [...moves.values()], meta: { cart } });
    }

    /* lines: [{itemId, qty, price}] dalam mata uang asal; extra: ongkir + bea masuk (rupiah),
       dibagi ke tiap barang sesuai nilainya sehingga harga modal = landed cost. */
    purchase({ date, contactId, items, rate = 1, currency = 'IDR', extra = 0, method, memo }) {
      if (!items.length) fail('Isi minimal satu barang.');
      const base = items.map(i => {
        if (!(i.qty > 0) || !(i.price > 0)) fail('Jumlah dan harga tiap barang harus lebih dari 0.');
        return Math.round(i.qty * i.price * rate);
      });
      const total = sum(base, v => v);
      if (total <= 0) fail('Nilai pembelian harus lebih dari 0.');
      let left = extra;
      const moves = items.map((i, k) => {
        const share = k === items.length - 1 ? left : Math.round(extra * base[k] / total);
        left -= share;
        return { itemId: i.itemId, qty: r3(i.qty), value: base[k] + share };
      });
      const inv = {};
      moves.forEach(m => { const b = this.item(m.itemId).biz; inv[b] = (inv[b] || 0) + m.value; });
      const lines = Object.keys(inv).map(b => dr(INVENTORY[b], inv[b], b));
      const credit = cr(METHODS[method], total + extra);
      if (method === 'utang') credit.ref = uid();
      lines.push(credit);
      return entry('beli', date, memo || `Pembelian dari ${this.contact(contactId)?.name || 'pemasok'}`, lines,
        { moves, contactId, meta: { items, rate, currency, extra } });
    }

    openingStock({ date, itemId, qty, cost }) {
      const it = this.item(itemId), value = Math.round(qty * cost);
      if (!(value > 0)) fail('Stok awal perlu jumlah dan harga modal.');
      return entry('awal', date, `Stok awal ${it.name}`,
        [dr(INVENTORY[it.biz], value, it.biz), cr('3-1000', value)], { moves: [{ itemId, qty: r3(qty), value }] });
    }

    opname({ date, itemId, actual, memo }) {
      const it = this.item(itemId), s = this.stockOf(itemId), diff = r3(actual - s.qty);
      if (!(actual >= 0)) fail('Jumlah fisik tidak boleh negatif.');
      if (!diff) fail('Jumlah fisik sama dengan catatan. Tidak ada yang perlu dikoreksi.');
      if (!s.qty) fail('Barang ini belum punya harga modal. Catat lewat menu Pembelian.');
      const value = actual === 0 ? s.value : Math.round(Math.abs(diff) * s.value / s.qty);
      if (!value) fail('Selisih terlalu kecil untuk dicatat dalam rupiah.');
      const inv = INVENTORY[it.biz];
      const lines = diff < 0
        ? [dr('6-6000', value, it.biz), cr(inv, value, it.biz)]
        : [dr(inv, value, it.biz), cr('6-6000', value, it.biz)];
      return entry('opname', date, memo || `Opname ${it.name}: ${s.qty} → ${actual} ${it.uom}`, lines,
        { moves: [{ itemId, qty: diff, value: diff < 0 ? -value : value }] });
    }

    rentInvoice({ date, contactId, period }) {
      const t = this.contact(contactId);
      if (this.hasPeriod('sewa', contactId, period)) fail(`Sewa ${t.name} untuk bulan ini sudah ditagih.`);
      const debit = dr('1-1300', t.amount, 'sewa');
      debit.ref = uid();
      return entry('sewa', date, `Tagihan sewa ${t.name}`, [debit, cr('4-4000', t.amount, 'sewa')], { contactId, period });
    }

    /* Melunasi (sebagian) tagihan piutang atau utang. */
    settle({ date, ref, account, amount, method }) {
      const o = this.outstanding(account).find(x => x.ref === ref) || fail('Tagihan tidak ditemukan.');
      if (!(amount > 0) || amount > o.amount) fail(`Jumlah harus antara 1 dan ${o.amount.toLocaleString('id-ID')}.`);
      const name = this.contact(o.contactId)?.name || '';
      const line = account === '1-1300' ? cr(account, amount, 'sewa') : dr(account, amount);
      line.ref = ref;
      return account === '1-1300'
        ? entry('terima', date, `Terima sewa ${name}`, [dr(METHODS[method], amount), line], { contactId: o.contactId })
        : entry('bayar', date, `Bayar utang ${name}`, [line, cr(METHODS[method], amount)], { contactId: o.contactId });
    }

    payroll({ date, contactId, period, bonus = 0, cut = 0, method }) {
      const k = this.contact(contactId), net = k.amount + bonus - cut;
      if (this.hasPeriod('gaji', contactId, period)) fail(`Gaji ${k.name} untuk bulan ini sudah dibayar.`);
      if (net <= 0) fail('Gaji bersih harus lebih dari 0.');
      return entry('gaji', date, `Gaji ${k.name}`, [dr('6-1000', net, k.biz), cr(METHODS[method], net)],
        { contactId, period, meta: { base: k.amount, bonus, cut } });
    }

    simple({ date, template, amount, biz = 'umum', method = 'tunai', memo }) {
      const [label, d, c] = TEMPLATES[template], cash = METHODS[method];
      return entry('kas', date, memo || label,
        [dr(d === '$' ? cash : d, amount, biz), cr(c === '$' ? cash : c, amount, biz)]);
    }

    manual({ date, memo, lines }) {
      if (!memo) fail('Keterangan jurnal belum diisi.');
      return entry('manual', date, memo, lines.map(l => ({
        acc: l.acc, biz: l.biz || 'umum', d: l.d || 0, c: l.c || 0,
        // Baris piutang/utang diberi ref supaya ikut muncul di daftar tagihan.
        ...(l.acc === '1-1300' || l.acc === '2-1100' ? { ref: uid() } : {}),
      })));
    }

    /* Catatan lama tidak pernah dihapus; pembatalan = jurnal balik. */
    reversal({ id, date }) {
      const e = this.entries.find(x => x.id === id);
      if (e.reversalOf) fail('Jurnal balik tidak bisa dibatalkan lagi.');
      if (this.reversedIds().has(id)) fail('Transaksi ini sudah dibatalkan.');
      if (date < e.date) fail('Tanggal pembatalan tidak boleh sebelum tanggal transaksi.');
      if (e.kind === 'beli' || e.kind === 'sewa') {
        const l = e.lines.find(x => x.ref);
        if (l && (this.outstanding(l.acc).find(o => o.ref === l.ref)?.amount || 0) !== l.d + l.c)
          fail('Tagihan ini sudah dibayar sebagian. Batalkan dulu pembayarannya.');
      }
      return entry(e.kind, date, `Pembatalan: ${e.memo}`, e.lines.map(l => ({ ...l, d: l.c, c: l.d })), {
        moves: e.moves.map(m => ({ itemId: m.itemId, qty: -m.qty, value: -m.value })),
        contactId: e.contactId, period: e.period, reversalOf: id,
      });
    }

    hasPeriod(kind, contactId, period) {
      const rev = this.reversedIds();
      return this.entries.some(e => e.kind === kind && e.contactId === contactId && e.period === period && !e.reversalOf && !rev.has(e.id));
    }

    /* ───────── laporan ───────── */

    lines({ from = '', to = '9999', biz } = {}) {
      const out = [];
      for (const e of this.entries) if (e.date >= from && e.date <= to)
        for (const l of e.lines) if (!biz || l.biz === biz) out.push({ ...l, e });
      return out;
    }

    /* Saldo per akun pada sisi normalnya. */
    balances(range) {
      const b = Object.fromEntries(ACCOUNTS.map(a => [a.code, 0]));
      for (const l of this.lines(range)) b[l.acc] += debitNormal(ACC[l.acc].type) ? l.d - l.c : l.c - l.d;
      return b;
    }

    income(range) {
      const b = this.balances(range);
      const t = type => sum(ACCOUNTS.filter(a => a.type === type), a => b[a.code]);
      const revenue = t('pendapatan'), hpp = t('hpp'), beban = t('beban');
      return { acc: b, revenue, hpp, gross: revenue - hpp, beban, net: revenue - hpp - beban };
    }

    balanceSheet(to) {
      const b = this.balances({ to }), yearStart = to.slice(0, 4) + '-01-01';
      const current = this.income({ from: yearStart, to }).net;
      const retained = this.income({ to }).net - current;
      const t = type => sum(ACCOUNTS.filter(a => a.type === type), a => b[a.code]);
      const assets = t('aset'), liabilities = t('kewajiban'), equity = t('modal') + retained + current;
      return { acc: b, assets, liabilities, equity, retained, current, diff: assets - liabilities - equity };
    }

    trialBalance({ from, to }) {
      const rows = Object.fromEntries(ACCOUNTS.map(a => [a.code, { open: 0, d: 0, c: 0 }]));
      for (const l of this.lines({ to })) {
        const r = rows[l.acc];
        if (l.e.date < from) r.open += l.d - l.c; else { r.d += l.d; r.c += l.c; }
      }
      return ACCOUNTS.map(a => ({ ...a, ...rows[a.code], close: rows[a.code].open + rows[a.code].d - rows[a.code].c }))
        .filter(r => r.open || r.d || r.c);
    }

    accountLedger(code, { from, to }) {
      const sign = debitNormal(ACC[code].type) ? 1 : -1;
      const all = this.lines({ to }).filter(l => l.acc === code)
        .sort((a, b) => a.e.date < b.e.date ? -1 : a.e.date > b.e.date ? 1 : a.e.seq - b.e.seq);
      let bal = sum(all.filter(l => l.e.date < from), l => sign * (l.d - l.c));
      const open = bal;
      const rows = all.filter(l => l.e.date >= from).map(l => ({ ...l, bal: bal += sign * (l.d - l.c) }));
      return { open, rows, close: bal };
    }

    cashflow({ from, to }) {
      const isCash = l => CASH.includes(l.acc);
      const sec = { operasi: {}, investasi: {}, pendanaan: {} };
      let open = 0, net = 0;
      for (const e of this.entries) {
        if (e.date > to) continue;
        const delta = sum(e.lines.filter(isCash), l => l.d - l.c);
        if (e.date < from) { open += delta; continue; }
        if (!delta) continue;
        const s = e.lines.some(l => l.acc.startsWith('1-2')) ? 'investasi'
          : e.lines.some(l => /^(3-|2-2)/.test(l.acc)) ? 'pendanaan' : 'operasi';
        const counter = e.lines.find(l => !isCash(l));
        const label = e.kind === 'kas' || e.kind === 'manual' ? ACC[counter.acc].name : KINDS[e.kind];
        sec[s][label] = (sec[s][label] || 0) + delta;
        net += delta;
      }
      return { ...sec, open, net, close: open + net };
    }

    /* Tagihan yang belum lunas untuk Piutang (1-1300) atau Utang (2-1100). */
    outstanding(account) {
      const sign = debitNormal(ACC[account].type) ? 1 : -1, by = new Map();
      for (const e of this.entries) for (const l of e.lines) {
        if (l.acc !== account || !l.ref) continue;
        const o = by.get(l.ref) || { ref: l.ref, date: e.date, contactId: e.contactId, memo: e.memo, period: e.period, amount: 0 };
        o.amount += sign * (l.d - l.c);
        by.set(l.ref, o);
      }
      return [...by.values()].filter(o => o.amount);
    }

    integrity() {
      const d = sum(this.entries, e => sum(e.lines, l => l.d)), c = sum(this.entries, e => sum(e.lines, l => l.c));
      const bs = this.balanceSheet('9999-12-31');
      const stock = sum([...this.stock.values()], s => s.value), inv = sum(INVENTORY_CODES, k => bs.acc[k]);
      const due = a => sum(this.outstanding(a), o => o.amount);
      return [
        { label: 'Total debit = total kredit', a: d, b: c },
        { label: 'Aset = kewajiban + modal', a: bs.assets, b: bs.liabilities + bs.equity },
        { label: 'Kartu stok = akun persediaan', a: stock, b: inv },
        { label: 'Daftar piutang sewa = akun piutang', a: due('1-1300'), b: bs.acc['1-1300'] },
        { label: 'Daftar utang = akun utang usaha', a: due('2-1100'), b: bs.acc['2-1100'] },
      ].map(x => ({ ...x, ok: x.a === x.b }));
    }

    months() { return [...new Set(this.entries.map(e => e.date.slice(0, 7)))].sort(); }

    /* ───────── proyeksi ─────────
       Dasar: rata-rata sampai 3 bulan penuh terakhir. Bila belum ada bulan penuh,
       bulan berjalan dihitung penuh secara proporsional per hari. */
    baseline(today) {
      const ym = today.slice(0, 7), full = this.months().filter(m => m < ym).slice(-3);
      const ranges = full.length ? full.map(m => ({ from: m + '-01', to: monthEnd(m) })) : [{ from: ym + '-01', to: today }];
      const k = full.length ? 1 / full.length : Number(monthEnd(ym).slice(8)) / Number(today.slice(8));
      const avg = code => Math.round(k * sum(ranges, r => this.balances(r)[code]));
      const units = ['edu', 'nasi', 'booth'].map(b => ({ biz: b, revenue: avg(SALES[b]), hpp: avg(COGS[b]) }));
      const known = ['4-4000', ...Object.values(SALES)];
      const rent = sum(this.contacts.filter(c => c.kind === 'penyewa' && c.active !== false), c => c.amount)
        + sum(ACCOUNTS.filter(a => a.type === 'pendapatan' && !known.includes(a.code)), a => avg(a.code));
      const fixed = sum(ACCOUNTS.filter(a => a.type === 'beban'), a => avg(a.code));
      const cash = this.balances({ to: today });
      return { months: full, units, rent, fixed, depreciation: avg('6-5000'), cash: cash['1-1100'] + cash['1-1200'] };
    }

    /* Perkiraan laba bulan berjalan sampai akhir bulan. Penjualan mengikuti laju harian
       (minggu pertama memakai rata-rata dasar); sewa dan biaya tetap yang belum dicatat
       diisi dari rata-rata dasar supaya laba tidak tampak terlalu besar di tengah bulan. */
    estimate(today) {
      const base = this.baseline(today), ym = today.slice(0, 7), day = Number(today.slice(8));
      const now = this.income({ from: ym + '-01', to: today }), k = Number(monthEnd(ym).slice(8)) / day;
      const sold = sum(Object.values(SALES), a => now.acc[a]);
      const sales = day < 7 ? sum(base.units, u => u.revenue) : Math.round(sold * k);
      const hpp = day < 7 ? sum(base.units, u => u.hpp) : Math.round(now.hpp * k);
      const revenue = sales + Math.max(now.revenue - sold, base.rent), beban = Math.max(now.beban, base.fixed);
      return { revenue, hpp, beban, net: revenue - hpp - beban };
    }
  }

  /* p: persen — volume (omzet), growth (per bulan), cost (harga bahan/HPP), fixed (biaya tetap) */
  function project(base, p, n, startYm) {
    const pc = x => 1 + (x || 0) / 100, rows = [];
    const variable = (k = 1) => ({
      revenue: sum(base.units, u => u.revenue) * pc(p.volume) * k,
      hpp: sum(base.units, u => u.hpp) * pc(p.volume) * pc(p.cost) * k,
    });
    const fixed = base.fixed * pc(p.fixed);
    let cash = base.cash;
    for (let i = 0; i < n; i++) {
      const v = variable(pc(p.growth) ** i);
      const net = v.revenue + base.rent - v.hpp - fixed;
      cash += net + base.depreciation;
      rows.push({ ym: addMonths(startYm, i), revenue: Math.round(v.revenue + base.rent), hpp: Math.round(v.hpp), fixed: Math.round(fixed), net: Math.round(net), cash: Math.round(cash) });
    }
    const v0 = variable(), margin = v0.revenue ? (v0.revenue - v0.hpp) / v0.revenue : 0;
    // Titik impas: penjualan yang laba kotornya pas menutup biaya tetap setelah dikurangi sewa masuk.
    const bep = margin > 0 ? Math.max(0, Math.round((fixed - base.rent) / margin)) : null;
    return {
      rows, margin, bep, sales: Math.round(v0.revenue),
      safety: bep === null || !v0.revenue ? null : 1 - bep / v0.revenue,
      total: sum(rows, r => r.net), firstLoss: rows.find(r => r.net < 0)?.ym || null, minCash: Math.min(...rows.map(r => r.cash)),
    };
  }

  const SCENARIOS = {
    pesimis: { label: 'Pesimis', volume: -40, growth: -4, cost: 10, fixed: 0 },
    dasar: { label: 'Dasar', volume: 0, growth: 0, cost: 0, fixed: 0 },
    optimis: { label: 'Optimis', volume: 10, growth: 3, cost: 0, fixed: 0 },
  };

  const dr = (acc, d, biz = 'umum') => ({ acc, biz, d, c: 0 });
  const cr = (acc, c, biz = 'umum') => ({ acc, biz, d: 0, c });
  const entry = (kind, date, memo, lines, extra = {}) => ({ id: uid(), kind, date, memo, lines, moves: [], ...extra });

  g.ERP = { UNITS, ACCOUNTS, ACC, KINDS, TEMPLATES, SCENARIOS, CASH, Book, project, uid, iso, addMonths, monthEnd, r3, sum };
})(globalThis);
