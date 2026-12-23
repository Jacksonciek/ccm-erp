/* Data DEMO: semua angka, harga, nama karyawan, dan pemasok di sini adalah contoh.
 * Transaksinya dibuat lewat mesin akuntansi yang sama dengan transaksi asli. */
(function (g) {
  'use strict';
  const { Book, uid, iso, addMonths, monthEnd } = g.ERP;

  const TOYS = [
    // sku, nama, harga jual, harga modal, stok minimum, bobot laku, pemasok
    ['EDU-01', 'Balok Kayu Susun 50 pcs', 145000, 82000, 8, 5, 'jkt'],
    ['EDU-02', 'Puzzle Peta Indonesia', 65000, 34000, 10, 8, 'jkt'],
    ['EDU-03', 'Kartu Baca Suku Kata', 45000, 21000, 12, 9, 'jkt'],
    ['EDU-04', 'Papan Hitung Sempoa', 85000, 46000, 8, 5, 'jkt'],
    ['EDU-05', 'Pasir Kinetik 1 kg', 95000, 52000, 8, 6, 'jkt'],
    ['EDU-06', 'Alat Musik Mini Set', 175000, 99000, 5, 3, 'jkt'],
    ['EDU-07', 'Magnetic Tiles 60 pcs', 325000, 188000, 5, 3, 'cn'],
    ['EDU-08', 'STEM Robot Tenaga Surya', 210000, 118000, 5, 3, 'cn'],
    ['EDU-09', 'Mikroskop Anak', 285000, 162000, 4, 2, 'cn'],
    ['EDU-10', 'Rubik Speed 3x3', 55000, 24000, 10, 7, 'cn'],
  ];
  const INGREDIENTS = [
    // kunci, nama, satuan, harga, minimum, isi ulang sampai, usaha
    ['beras', 'Beras', 'kg', 14500, 15, 60, 'nasi'],
    ['telur', 'Telur', 'butir', 2100, 60, 240, 'nasi'],
    ['ayam', 'Ayam Fillet', 'kg', 48000, 6, 24, 'nasi'],
    ['nori', 'Nori', 'lembar', 1600, 50, 200, 'nasi'],
    ['mayo', 'Mayones', 'kg', 42000, 2, 8, 'nasi'],
    ['minyak', 'Minyak Goreng', 'liter', 18500, 5, 20, 'nasi'],
    ['saus', 'Saus Teriyaki', 'liter', 52000, 2, 8, 'nasi'],
    ['box', 'Kotak Makan', 'pcs', 900, 100, 500, 'nasi'],
    ['es', 'Es Batu', 'kg', 2000, 20, 90, 'booth'],
    ['teh', 'Teh Seduh', 'kg', 78000, 1, 4, 'booth'],
    ['susu', 'Susu UHT', 'liter', 19500, 10, 45, 'booth'],
    ['gula', 'Gula Cair', 'liter', 21000, 4, 16, 'booth'],
    ['kopi', 'Biji Kopi', 'kg', 165000, 1, 4, 'booth'],
    ['matcha', 'Bubuk Matcha', 'kg', 290000, 0.4, 1.6, 'booth'],
    ['cup', 'Gelas & Tutup', 'pcs', 750, 150, 700, 'booth'],
  ];
  const MENUS = [
    ['NSM-01', 'Nasi Ayam Teriyaki', 25000, 'nasi', 9, { beras: .12, ayam: .1, saus: .03, minyak: .02, box: 1 }],
    ['NSM-02', 'Nasi Telur Mentai', 19000, 'nasi', 8, { beras: .12, telur: 2, mayo: .03, nori: 1, minyak: .02, box: 1 }],
    ['NSM-03', 'Nasi Chicken Katsu', 27000, 'nasi', 7, { beras: .12, ayam: .11, telur: 1, minyak: .06, box: 1 }],
    ['NSM-04', 'Onigiri Ayam Mayo', 12000, 'nasi', 8, { beras: .07, ayam: .03, mayo: .015, nori: 1 }],
    ['BTC-01', 'Es Teh Lemon', 10000, 'booth', 12, { teh: .008, gula: .03, es: .15, cup: 1 }],
    ['BTC-02', 'Thai Tea', 14000, 'booth', 10, { teh: .012, susu: .08, gula: .03, es: .15, cup: 1 }],
    ['BTC-03', 'Es Kopi Susu', 17000, 'booth', 11, { kopi: .015, susu: .12, gula: .02, es: .15, cup: 1 }],
    ['BTC-04', 'Matcha Latte', 19000, 'booth', 6, { matcha: .006, susu: .15, gula: .02, es: .15, cup: 1 }],
  ];

  g.ERP.demo = function (today = iso(new Date())) {
    let s = 20260701; // acak tetap: demo selalu menghasilkan angka yang sama untuk hari yang sama
    const rnd = () => { s = (s * 1664525 + 1013904223) % 4294967296; return s / 4294967296; };
    const by = {}, items = [], contacts = [];
    const add = (key, o) => { const it = { id: uid(), min: 0, recipe: [], active: true, ...o }; by[key] = it; items.push(it); };
    TOYS.forEach(([sku, name, price, , min]) => add(sku, { sku, name, kind: 'mainan', biz: 'edu', uom: 'pcs', price, min }));
    INGREDIENTS.forEach(([k, name, uom, , min, , biz], i) => add(k, { sku: 'BHN-' + String(i + 1).padStart(2, '0'), name, kind: 'bahan', biz, uom, price: 0, min }));
    MENUS.forEach(([sku, name, price, biz, , rec]) => add(sku, {
      sku, name, kind: 'menu', biz, uom: 'porsi', price, recipe: Object.entries(rec).map(([k, qty]) => ({ itemId: by[k].id, qty })),
    }));
    const who = (key, o) => { const c = { id: uid(), amount: 0, detail: '', biz: 'umum', active: true, ...o }; by[key] = c; contacts.push(c); };
    who('jkt', { kind: 'pemasok', name: 'Grosir Mainan Jakarta', detail: 'Jakarta' });
    who('cn', { kind: 'pemasok', name: 'Guangzhou Edu Toys', detail: 'Impor' });
    who('psr', { kind: 'pemasok', name: 'Pasar & Toko Bahan', detail: 'Lokal' });
    who('clc', { kind: 'penyewa', name: 'Creative Learning Centre', amount: 3500000, detail: 'Ruang les lantai 2', biz: 'sewa' });
    who('ck', { kind: 'penyewa', name: 'Creativkids', amount: 2500000, detail: 'Ruang kelas depan', biz: 'sewa' });
    who('k1', { kind: 'karyawan', name: 'Karyawan Toko', amount: 3200000, detail: 'Penjaga toko mainan', biz: 'edu' });
    who('k2', { kind: 'karyawan', name: 'Juru Masak', amount: 3800000, detail: 'Dapur', biz: 'nasi' });
    who('k3', { kind: 'karyawan', name: 'Pramusaji', amount: 3000000, detail: 'Layanan makanan', biz: 'nasi' });
    who('k4', { kind: 'karyawan', name: 'Barista', amount: 3300000, detail: 'Bar minuman', biz: 'booth' });

    const book = new Book({ items, contacts });
    const post = e => { e.seq = book.entries.length + 1; e.meta = e.meta || {}; return book.add(e); };
    const simple = (date, template, amount, biz, method = 'bank') => post(book.simple({ date, template, amount, biz, method }));

    const start = addMonths(today.slice(0, 7), -5);
    simple(start + '-01', 'modal', 160000000, 'umum');
    simple(start + '-01', 'tarik', 15000000, 'umum');
    simple(start + '-01', 'alat', 48000000, 'umum');

    // Pertumbuhan penjualan per bulan: bulan pertama sepi (rugi), lalu naik dan sempat turun.
    const pace = [.42, .74, .95, .88, 1.06, 1.12];
    const price = v => Math.round(v * (.97 + rnd() * .08) / 100) * 100;
    const buyToys = (date, supplier, fill, method) => {
      const list = TOYS.filter(t => t[6] === supplier).map(t => ({ t, qty: Math.ceil(t[5] * fill) - Math.floor(book.stockOf(by[t[0]].id).qty) })).filter(x => x.qty > 0);
      if (!list.length) return;
      const imp = supplier === 'cn', rate = imp ? 2280 : 1;
      post(book.purchase({
        date, contactId: by[supplier].id, method, rate, currency: imp ? 'CNY' : 'IDR',
        // Impor: ~82% dari harga modal adalah harga barang, sisanya ongkir + bea masuk.
        items: list.map(({ t, qty }) => ({ itemId: by[t[0]].id, qty, price: imp ? Math.round(t[3] * .82 / rate * 10) / 10 : t[3] })),
        extra: Math.round(list.reduce((a, { t, qty }) => a + t[3] * qty, 0) * (imp ? .18 : .02) / 1000) * 1000,
        memo: imp ? 'Impor mainan dari Guangzhou' : 'Kulakan mainan dari Jakarta',
      }));
    };
    const buyFood = date => {
      for (const biz of ['nasi', 'booth']) {
        const need = INGREDIENTS.filter(i => i[6] === biz && book.stockOf(by[i[0]].id).qty < i[4] * 1.7);
        if (need.length) post(book.purchase({
          date, contactId: by.psr.id, method: 'tunai',
          items: need.map(i => ({ itemId: by[i[0]].id, qty: Math.ceil((i[5] - book.stockOf(by[i[0]].id).qty) * 10) / 10, price: price(i[3]) })),
          memo: biz === 'nasi' ? 'Belanja bahan Nasimura' : 'Belanja bahan Boothcin',
        }));
      }
    };
    const pick = list => { let r = rnd() * list.reduce((a, x) => a + x[1], 0); return list.find(x => (r -= x[1]) < 0) || list[0]; };
    const sellDay = (date, biz, count) => {
      const pool = biz === 'edu' ? TOYS.map(t => [t[0], t[5]]) : MENUS.filter(m => m[3] === biz).map(m => [m[0], m[4]]);
      const qty = {};
      for (let i = 0; i < count; i++) { const k = pick(pool)[0]; qty[k] = (qty[k] || 0) + 1; }
      const cart = Object.entries(qty).map(([k, q]) => ({ itemId: by[k].id, qty: biz === 'edu' ? Math.min(q, book.stockOf(by[k].id).qty) : q, price: by[k].price })).filter(c => c.qty);
      if (!cart.length) return;
      const total = cart.reduce((a, c) => a + c.qty * c.price, 0);
      post(book.sale({ date, cart, bankPart: Math.round(total * (.45 + rnd() * .25) / 1000) * 1000, memo: `Rekap penjualan ${g.ERP.UNITS[biz]}` }));
    };

    for (let m = 0; m < 6; m++) {
      const ym = addMonths(start, m), last = Number(monthEnd(ym).slice(8));
      for (let d = 1; d <= last; d++) {
        const date = `${ym}-${String(d).padStart(2, '0')}`;
        if (date > today) break;
        const weekend = [0, 6].includes(new Date(date + 'T00:00').getDay());
        if (d === 1) {
          buyToys(date, 'jkt', 6.5, m ? 'utang' : 'bank');
          if (m % 2 === 0) buyToys(date, 'cn', 11, 'bank');
          if (m) ['clc', 'ck'].forEach(k => post(book.rentInvoice({ date, contactId: by[k].id, period: ym })));
        }
        buyFood(date);
        const k = pace[m] * (weekend ? 1.35 : .9);
        sellDay(date, 'edu', Math.round((3.4 + rnd() * 4.4) * k));
        sellDay(date, 'nasi', Math.round((22 + rnd() * 12) * k));
        sellDay(date, 'booth', Math.round((28 + rnd() * 16) * k));
        const due = (acc, c) => book.outstanding(acc).find(o => o.contactId === by[c].id);
        const settle = (acc, c) => { const o = due(acc, c); if (o) post(book.settle({ date, ref: o.ref, account: acc, amount: o.amount, method: 'bank' })); };
        if (d === 5) settle('1-1300', 'clc');
        if (d === 9 && m < 5) settle('1-1300', 'ck'); // bulan berjalan: Creativkids sengaja belum lunas
        if (d === 7) simple(date, 'setor', Math.floor(book.balances()['1-1100'] * .7 / 100000) * 100000, 'umum');
        if (d === 20) simple(date, 'setor', Math.floor(book.balances()['1-1100'] * .7 / 100000) * 100000, 'umum');
        if (d === 10) simple(date, 'listrik', price(3100000), 'umum');
        if (d === 12) simple(date, 'internet', 385000, 'umum');
        if (d === 15) simple(date, 'promo', price(m === 0 ? 2500000 : 900000), 'umum');
        if (d === 18) simple(date, 'rawat', price(450000), 'umum', 'tunai');
        if (d === 22 && m < 5) settle('2-1100', 'jkt');
        if (d === 28) ['k1', 'k2', 'k3', 'k4'].forEach(k => post(book.payroll({ date, contactId: by[k].id, period: ym, method: 'bank' })));
        if (d === last) {
          simple(date, 'susut', 1000000, 'umum');
          if (m >= 2) simple(date, 'prive', 3000000, 'umum');
          const egg = book.stockOf(by.telur.id).qty;
          if (egg > 10) post(book.opname({ date, itemId: by.telur.id, actual: egg - 4, memo: 'Opname: 4 telur pecah' }));
        }
      }
    }
    return { items, contacts, entries: book.entries };
  };
})(globalThis);
