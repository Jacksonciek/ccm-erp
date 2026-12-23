/* Tampilan. Semua angka diambil dari Book (ledger.js); berkas ini tidak menghitung akuntansi sendiri. */
(function () {
  'use strict';
  const { UNITS, ACCOUNTS, ACC, KINDS, TEMPLATES, SCENARIOS, Book, project, uid, iso, addMonths, monthEnd, r3, sum } = ERP;
  const $ = (s, el = document) => el.querySelector(s), $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const view = $('#view'), dlg = $('#dlg');
  const today = () => iso(new Date());

  /* ───────── template aman: semua nilai di-escape kecuali hasil html`` ───────── */
  class Raw { constructor(s) { this.s = s; } toString() { return this.s; } }
  const esc = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const put = v => v instanceof Raw ? v.s : Array.isArray(v) ? v.map(put).join('') : v == null || v === false ? '' : esc(v);
  const html = (s, ...v) => new Raw(s.reduce((a, x, i) => a + put(v[i - 1]) + x));
  const icon = n => html`<svg class="i" aria-hidden="true"><use href="#i-${n}"/></svg>`;

  /* ───────── format ───────── */
  const id = (n, o) => Math.abs(n).toLocaleString('id-ID', o);
  const neg = n => (n < 0 ? '−' : '');
  const rp = n => `${neg(n)}Rp ${id(n)}`;
  const scale = n => { const a = Math.abs(n); return a >= 1e9 ? [1e9, 'M'] : a >= 1e6 ? [1e6, 'jt'] : a >= 1e3 ? [1e3, 'rb'] : [1, '']; };
  const short = (n, digits = 1) => { const [k, s] = scale(n); return [neg(n) + id(n / k, { maximumFractionDigits: digits }), s]; };
  const jt = n => 'Rp ' + short(n).join(' ').trim();
  const pct = n => `${neg(n)}${id(n * 100, { maximumFractionDigits: 1 })}%`;
  const qty = n => n.toLocaleString('id-ID', { maximumFractionDigits: 3 });
  const dt = (d, o = { day: 'numeric', month: 'short', year: 'numeric' }) => new Date(d + 'T00:00').toLocaleDateString('id-ID', o);
  const month = (ym, o = { month: 'long', year: 'numeric' }) => dt(ym + '-01', o);
  const acct = n => n < 0 ? `(${id(n)})` : id(n);
  const cell = (n, cls = '') => html`<td class="n ${cls}" data-v="${n}">${n ? acct(n) : '–'}</td>`;
  const entryNo = e => `${{ jual: 'PJ', beli: 'PB', bayar: 'BU', sewa: 'SW', terima: 'TS', gaji: 'GJ', kas: 'KB', opname: 'OP', awal: 'SA', manual: 'JM' }[e.kind]}-${String(e.seq).padStart(5, '0')}`;
  const tag = (ok, text) => html`<span class="tag ${ok ? 'up' : 'down'}">${icon(ok ? 'check' : 'warn')}${text}</span>`;

  /* ───────── keadaan aplikasi ───────── */
  let store, book;
  const ui = { period: today().slice(0, 7), opsMonth: today().slice(0, 7), account: '1-1100', posBiz: 'all', cart: new Map(), pay: 'tunai', scenario: 'dasar', horizon: 6, params: { ...SCENARIOS.dasar } };

  const PAGES = [
    ['', 'Beranda', 'grid', 'Beranda'], ['kasir', 'Kasir', 'cart', 'Kasir & Rekap'], ['stok', 'Stok', 'box', 'Stok Barang'],
    ['beli', 'Beli', 'truck', 'Pembelian & Utang'], ['operasional', 'Operasi', 'wallet', 'Sewa, Gaji & Biaya'],
    ['laporan', 'Laporan', 'book', 'Laporan Akuntansi'], ['proyeksi', 'Proyeksi', 'trend', 'Proyeksi Laba & Rugi'], ['pengaturan', 'Pengaturan', 'gear', 'Pengaturan'],
  ];
  const route = () => { const [p = '', t = ''] = location.hash.replace(/^#\/?/, '').split('/'); return PAGES.some(x => x[0] === p) ? [p, t] : ['', '']; };

  async function post(build) {
    for (const e of await store.sync(book.entries.at(-1)?.seq || 0)) book.add(e);
    const e = build(book);
    e.meta = e.meta || {};
    book.check(e);
    e.seq = await store.post(e);
    return book.add(e);
  }
  async function saveRow(table, row) {
    await store.save(table, row);
    const i = book[table].findIndex(x => x.id === row.id);
    if (i < 0) book[table].push(row); else book[table][i] = row;
  }

  let toastTimer;
  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.classList.add('on');
    clearTimeout(toastTimer); toastTimer = setTimeout(() => t.classList.remove('on'), 3200);
  }

  /* ───────── pemberitahuan ───────── */
  function alerts() {
    const out = [], ym = today().slice(0, 7), b = book.balances();
    const low = book.items.filter(i => i.active && i.kind !== 'menu' && i.min > 0 && book.stockOf(i.id).qty <= i.min);
    low.forEach(i => out.push([`${i.name}: sisa ${qty(book.stockOf(i.id).qty)} ${i.uom}, minimum ${qty(i.min)}`, '#/stok/' + (i.kind === 'mainan' ? '' : 'bahan')]));
    book.outstanding('1-1300').forEach(o => out.push([`${book.contact(o.contactId)?.name || o.memo}: sewa ${o.period ? month(o.period) : ''} belum lunas ${rp(o.amount)}`, '#/operasional']));
    tenants().filter(t => !book.hasPeriod('sewa', t.id, ym)).forEach(t => out.push([`${t.name}: sewa ${month(ym)} belum ditagih`, '#/operasional']));
    book.outstanding('2-1100').forEach(o => out.push([`${book.contact(o.contactId)?.name || o.memo}: utang ${rp(o.amount)} sejak ${dt(o.date)}`, '#/beli']));
    if (Number(today().slice(8)) >= 25) staff().filter(k => !book.hasPeriod('gaji', k.id, ym)).forEach(k => out.push([`${k.name}: gaji ${month(ym)} belum dibayar`, '#/operasional/gaji']));
    ['1-1100', '1-1200'].forEach(a => b[a] < 0 && out.push([`Saldo ${ACC[a].name} minus ${rp(-b[a])}. Periksa pencatatan.`, '#/laporan/buku-besar']));
    return out;
  }
  const people = kind => book.contacts.filter(c => c.kind === kind && c.active).sort((a, b) => a.name.localeCompare(b.name));
  const tenants = () => people('penyewa'), staff = () => people('karyawan');

  /* ───────── kerangka ───────── */
  function chrome() {
    const [p] = route(), page = PAGES.find(x => x[0] === p), n = alerts().length;
    const link = ([k, label, ic]) => html`<a href="#/${k}" aria-label="${label}" ${k === p ? html`aria-current="page"` : ''}>${icon(ic)}<span>${label}</span></a>`;
    $('#sidebar').innerHTML = html`<a class="logo" href="#/" aria-label="CCM ERP"><svg aria-hidden="true"><use href="#i-logo"/></svg></a>
      <nav class="nav" aria-label="Menu utama">${PAGES.slice(0, 7).map(link)}</nav><div class="side-foot">${link(PAGES[7])}</div>`;
    $('#header').innerHTML = html`<div><div class="hello">${p ? 'CCM ERP' : 'Selamat datang'}</div><div class="who">${p ? page[3] : 'CCM ERP'}</div></div>
      <div class="tools">
        <button class="tool" style="--i:0" data-act="quick" aria-label="Catat transaksi">${icon('plus')}</button>
        <button class="tool" style="--i:1" data-act="search" aria-label="Cari">${icon('search')}</button>
        <button class="tool" style="--i:2" data-act="alerts" aria-label="Pemberitahuan: ${n}">${icon('bell')}${n ? html`<b>${n}</b>` : ''}</button>
        <a class="tool avatar" style="--i:3" href="#/pengaturan" aria-label="Pengaturan"><svg aria-hidden="true"><use href="#i-avatar"/></svg></a>
      </div>`;
  }

  let lastRoute = null;
  function render() {
    const [p, t] = route(), key = p + '/' + t, fresh = key !== lastRoute;
    // Kerangka hanya dianimasikan sekali; perbarui isinya saat halaman atau jumlah pemberitahuan berubah.
    chrome();
    if (lastRoute !== null) $$('.logo, .hello, .who, .tool').forEach(e => { e.style.animation = 'none'; });
    view.classList.toggle('enter', fresh);
    view.innerHTML = views[p](t);
    if (fresh) view.scrollTop = 0;
    lastRoute = key;
    document.title = (p ? PAGES.find(x => x[0] === p)[3] + ' · ' : '') + 'CCM ERP';
    afterRender[p]?.();
    MOTION.page(fresh);
    if (p === 'proyeksi') MOTION.chart();
  }

  const views = {};
  const afterRender = {};

  /* ───────── beranda ───────── */
  const UNIT_ICON = { edu: 'toy', nasi: 'bowl', booth: 'cup', sewa: 'door' };

  function wavePath(pts, w) {
    const seg = (a, b) => `C${(a[0] + b[0]) / 2},${a[1]} ${(a[0] + b[0]) / 2},${b[1]} ${b[0]},${b[1]}`;
    const first = [0, pts[0][1] + 10], last = [w, pts.at(-1)[1] + 6], all = [first, ...pts, last];
    const join = list => `M${list[0]}` + list.slice(1).map((p, i) => seg(list[i], p)).join('');
    return { actual: join(all.slice(0, 4)), plan: join(all.slice(3)), area: join(all) + `L${w},230L0,230Z` };
  }

  views[''] = () => {
    const now = today(), ym = now.slice(0, 7), inc = book.income({ from: ym + '-01', to: now }), est = book.estimate(now);
    const next = project(book.baseline(now), SCENARIOS.dasar, 2, addMonths(ym, 1)).rows;
    const cols = [-3, -2, -1, 0, 1, 2].map(i => {
      const m = addMonths(ym, i), r = i < 0 ? book.income({ from: m + '-01', to: monthEnd(m) }) : i === 0 ? est : null, f = i > 0 ? next[i - 1] : null;
      const v = r ? { net: r.net, revenue: r.revenue, hpp: r.hpp, beban: r.beban } : { net: f.net, revenue: f.revenue, hpp: f.hpp, beban: f.fixed };
      return { m, i, ...v };
    });
    const max = Math.max(...cols.map(c => c.net)), min = Math.min(...cols.map(c => c.net)), span = max - min || 1;
    const pts = cols.map((c, k) => [(k + .5) / 6 * 835, max === min ? 90 : 24 + (max - c.net) / span * 118]);
    const w = wavePath(pts, 835), bs = book.balanceSheet(now), unpaid = staff().filter(k => !book.hasPeriod('gaji', k.id, ym)).length;
    const [big, unit] = short(bs.assets), rail = ['edu', 'nasi', 'booth', 'sewa'].map(b => [b, book.income({ from: ym + '-01', to: now, biz: b })]);
    const dir = k => { const a = cols[k - 1], d = a ? cols[k].net - a.net : 0; return !a || Math.abs(d) < Math.abs(a.net) * .03 ? 'flat' : d > 0 ? 'up' : 'down'; };
    return html`<div class="dash">
      <section class="hero">
        <span class="chip">Ringkasan Usaha</span>
        <h1><span class="ln"><span>${inc.net < 0 ? 'Rugi' : 'Laba'} ${month(ym, { month: 'long' })}</span></span><span class="ln"><span>${jt(Math.abs(inc.net))}</span></span></h1>
        <p class="blurb">Omzet ${jt(inc.revenue)} sampai ${dt(now, { day: 'numeric', month: 'long' })}, dikurangi HPP ${jt(inc.hpp)} dan biaya ${jt(inc.beban)}. ${unpaid ? `Gaji ${unpaid} karyawan belum dicatat. ` : ''}Perkiraan sampai akhir bulan: ${est.net < 0 ? 'rugi' : 'laba'} ${jt(Math.abs(est.net))}.</p>
      </section>
      <section class="rail">
        <a class="card big" href="#/laporan/neraca" style="--i:0">
          <div class="place">Total Aset ${icon('book')}</div>
          <div><div class="big-temp">${big}<i>${unit}</i></div><div style="margin-top:1rem">${tag(bs.diff === 0, bs.diff === 0 ? 'Neraca seimbang' : `Neraca selisih ${rp(bs.diff)}`)}</div></div>
          <div class="metrics">${[['Kas & bank', bs.acc['1-1100'] + bs.acc['1-1200']], ['Piutang', bs.acc['1-1300']], ['Utang', bs.liabilities]].map(([l, v]) => html`<div><small>${l}</small>${short(v).join(' ')}</div>`)}</div>
        </a>
        ${rail.map(([b, r], k) => html`<a class="card row" href="#/laporan/laba-rugi" style="--i:${k + 1}">
          <div><span class="sub">${{ edu: 'Mainan edukasi', nasi: 'Makanan', booth: 'Minuman', sewa: `${tenants().length} penyewa` }[b]}</span><strong>${UNITS[b]}</strong><span class="sub">Laba kotor ${short(r.gross).join(' ')}</span></div>
          <div class="val">${short(r.revenue).join(' ')}${icon(UNIT_ICON[b])}</div></a>`)}
      </section>
      <section class="forecast" aria-label="Laba bersih per bulan">
        <div class="cap"><span>Laba bersih per bulan, juta rupiah</span><span class="key">Tercatat</span><span class="key dash-key">Perkiraan</span></div>
        <div class="six">${cols.map((c, k) => html`<div class="temp" style="--i:${k}" tabindex="0" data-tip="${month(c.m)}${c.i < 0 ? '' : ' (perkiraan)'}
Pendapatan ${rp(c.revenue)}
HPP ${rp(c.hpp)}
Biaya ${rp(c.beban)}
Laba bersih ${rp(c.net)}">${neg(c.net)}${id(c.net / 1e6, { maximumFractionDigits: 1 })}${icon(dir(k))}</div>`)}</div>
        <svg class="wave" viewBox="0 0 835 230" preserveAspectRatio="none" aria-hidden="true">
          <clipPath id="wclip"><rect class="wipe" width="835" height="260" y="-10"/></clipPath>
          <g clip-path="url(#wclip)"><path d="${w.area}" fill="url(#wf)"/>
            <path d="${w.plan}" fill="none" stroke="#fff" stroke-width="3" stroke-dasharray="7 7" vector-effect="non-scaling-stroke"/></g>
          ${[[6.2, .17], [4.6, .26], [3.4, 1]].map(([sw, o]) => html`<path class="wline" pathLength="1" d="${w.actual}" fill="none" stroke="url(#wg)" stroke-width="${sw}" stroke-opacity="${o}" stroke-linecap="round"/>`)}
        </svg>
        <div class="six days">${cols.map((c, k) => html`<span class="${c.i ? '' : 'on'}" style="--i:${k}">${month(c.m, { month: 'short' })}</span>`)}</div>
      </section>
    </div>`;
  };

  /* ───────── kasir ───────── */
  const sellable = () => book.items.filter(i => i.active && i.kind !== 'bahan').sort((a, b) => a.sku.localeCompare(b.sku));
  const available = i => i.kind === 'mainan' ? Math.floor(book.stockOf(i.id).qty)
    : i.recipe.length ? Math.max(0, Math.min(...i.recipe.map(r => Math.floor(r3(book.stockOf(r.itemId).qty / r.qty))))) : 0;

  views.kasir = () => html`<div class="page">
    <div class="bar"><div class="tabs" role="group" aria-label="Usaha">${[['all', 'Semua'], ['edu', UNITS.edu], ['nasi', UNITS.nasi], ['booth', UNITS.booth]].map(([k, l]) => html`<button data-act="posBiz" data-arg="${k}" aria-pressed="${ui.posBiz === k}">${l}</button>`)}</div>
      <input class="search" type="search" id="pos-q" placeholder="Cari barang atau menu" aria-label="Cari barang atau menu"></div>
    <div class="pos ${ui.cart.size ? 'has' : ''}"><div class="goods" style="margin-top:0">${sellable().filter(i => ui.posBiz === 'all' || i.biz === ui.posBiz).map(i => {
      const n = available(i);
      return html`<button class="card good" data-act="cartAdd" data-arg="${i.id}" data-name="${i.name.toLowerCase()} ${i.sku.toLowerCase()}" ${n ? '' : 'disabled'}>
        ${icon(UNIT_ICON[i.biz])}<strong>${i.name}</strong><span><b>${rp(i.price)}</b><span>${n ? `${qty(n)} ${i.uom}` : 'Habis'}</span></span></button>`;
    })}</div><section class="card cart" id="cart" aria-label="Keranjang"></section></div>
    <div id="paybar"></div></div>`;

  const cartLines = () => [...ui.cart].map(([itemId, q]) => ({ itemId, qty: q, price: book.item(itemId).price }));
  const cartTotal = () => sum(cartLines(), c => c.qty * c.price);

  function drawCart() {
    const el = $('#cart'), total = cartTotal(), date = $('#pos-date')?.value || today(), paid = $('#pos-paid')?.value || '';
    el.innerHTML = html`<h2>Keranjang</h2>${ui.cart.size ? html`<ul>${cartLines().map(c => {
      const i = book.item(c.itemId);
      return html`<li><div><b>${i.name}</b><div class="muted">${rp(c.qty * c.price)}</div></div><div class="qty">
        <button data-act="cartDec" data-arg="${i.id}" aria-label="Kurangi ${i.name}">${icon('minus')}</button>
        <input type="number" min="0" inputmode="numeric" value="${c.qty}" data-cart="${i.id}" aria-label="Jumlah ${i.name}">
        <button data-act="cartAdd" data-arg="${i.id}" aria-label="Tambah ${i.name}">${icon('plus')}</button></div></li>`;
    })}</ul>` : html`<p class="empty">Pilih barang atau menu untuk mulai.</p>`}
      <div class="fields"><label class="f">Tanggal<input type="date" id="pos-date" value="${date}" max="${today()}"></label>
        <label class="f">Dibayar dengan<select id="pos-pay"><option value="tunai">Tunai</option><option value="bank" ${ui.pay === 'bank' ? 'selected' : ''}>QRIS / transfer</option></select></label>
        ${ui.pay === 'tunai' ? html`<label class="f full">Uang diterima (opsional)<input id="pos-paid" data-money inputmode="numeric" value="${paid}" placeholder="Untuk menghitung kembalian"></label>` : ''}</div>
      <div class="total"><span>Total</span><b>${rp(total)}</b></div><p id="change" class="muted" hidden></p><p class="err" id="pos-err" role="alert"></p>
      <button class="btn main" style="width:100%" data-act="checkout" ${ui.cart.size ? '' : 'disabled'}>Simpan penjualan</button>
      <p class="hint" style="margin-top:1.2rem">Untuk rekap harian, isi total jumlah terjual per barang lalu pilih tanggalnya.</p>`;
    $('#paybar').innerHTML = ui.cart.size ? html`<button class="btn main paybar" data-act="toCart"><span>${sum(cartLines(), c => c.qty)} barang</span><span>${rp(total)}</span></button>` : '';
    $('.pos').classList.toggle('has', ui.cart.size > 0);
    drawChange();
  }
  function drawChange() {
    const el = $('#change'), v = money($('#pos-paid')?.value);
    el.hidden = !v || !ui.cart.size;
    el.textContent = v >= cartTotal() ? `Kembalian ${rp(v - cartTotal())}` : `Uang kurang ${rp(cartTotal() - v)}`;
  }
  afterRender.kasir = drawCart;

  /* ───────── stok ───────── */
  const tabs = (base, list, cur) => html`<nav class="tabs" aria-label="Bagian">${list.map(([k, l]) => html`<a href="#/${base}${k ? '/' + k : ''}" ${k === cur ? html`aria-current="page"` : ''}>${l}</a>`)}</nav>`;
  const stat = (label, value, cls = '') => html`<div class="card stat"><span>${label}</span><b class="${cls}">${value}</b></div>`;
  const table = (head, rows, empty = 'Belum ada data.') => rows.length ? html`<div class="x"><table><thead><tr>${head}</tr></thead><tbody>${rows}</tbody></table></div>` : html`<p class="empty">${empty}</p>`;
  const recipeCost = i => sum(i.recipe, r => r.qty * book.avgCost(r.itemId));

  views.stok = tab => {
    const kind = { '': 'mainan', bahan: 'bahan', menu: 'menu' }[tab] || 'mainan';
    const list = book.items.filter(i => i.active && i.kind === kind).sort((a, b) => a.sku.localeCompare(b.sku));
    const value = k => sum(book.items.filter(i => i.kind === k), i => book.stockOf(i.id).value);
    const low = book.items.filter(i => i.active && i.kind !== 'menu' && i.min > 0 && book.stockOf(i.id).qty <= i.min).length;
    const name = i => html`<td><button class="link" data-act="item" data-arg="${i.id}">${i.name}</button><small>${i.sku}${kind === 'mainan' ? '' : ' · ' + UNITS[i.biz]}</small></td>`;
    const margin = (p, c) => html`<td class="n ${p > c ? '' : 'down'}">${p ? pct((p - c) / p) : '–'}</td>`;
    const status = i => { const s = book.stockOf(i.id).qty; return !s ? tag(false, 'Habis') : i.min > 0 && s <= i.min ? tag(false, 'Menipis') : tag(true, 'Aman'); };
    return html`<div class="page">
      <div class="bar">${tabs('stok', [['', 'Mainan'], ['bahan', 'Bahan baku'], ['menu', 'Menu & resep']], kind === 'mainan' ? '' : kind)}
        <div>${kind === 'menu' ? '' : html`<button class="btn" data-act="opname">Stok opname</button>`}<button class="btn main" data-act="itemForm" data-kind="${kind}">${icon('plus')}Tambah ${kind}</button></div></div>
      <div class="stats">${stat('Nilai stok mainan', rp(value('mainan')))}${stat('Nilai stok bahan', rp(value('bahan')))}${stat('Perlu diisi ulang', `${low} barang`, low ? 'down' : '')}</div>
      <section class="card">${kind === 'menu'
        ? table(html`<th>Menu</th><th class="n">Harga jual</th><th class="n">Modal per porsi</th><th class="n">Margin</th><th class="n opt">Bisa dibuat</th>`,
          list.map(i => { const c = recipeCost(i); return html`<tr>${name(i)}<td class="n">${rp(i.price)}</td><td class="n">${rp(Math.round(c))}</td>${margin(i.price, c)}<td class="n opt">${qty(available(i))} ${i.uom}</td></tr>`; }))
        : table(html`<th>Barang</th><th class="n">Stok</th><th class="n opt">Minimum</th><th class="n">Harga modal</th>${kind === 'mainan' ? html`<th class="n">Harga jual</th><th class="n opt">Margin</th>` : ''}<th class="n opt">Nilai stok</th><th class="opt">Status</th>`,
          list.map(i => { const s = book.stockOf(i.id), c = book.avgCost(i.id); return html`<tr>${name(i)}<td class="n ${i.min > 0 && s.qty <= i.min ? 'down' : ''}">${qty(s.qty)} ${i.uom}</td><td class="n opt">${qty(i.min)}</td><td class="n">${rp(Math.round(c))}</td>${kind === 'mainan' ? html`<td class="n">${rp(i.price)}</td>${c ? html`<td class="n opt ${i.price > c ? '' : 'down'}">${pct((i.price - c) / (i.price || 1))}</td>` : html`<td class="n opt">–</td>`}` : ''}<td class="n opt">${rp(s.value)}</td><td class="opt">${status(i)}</td></tr>`; }))}
      </section></div>`;
  };

  /* ───────── pembelian ───────── */
  views.beli = () => {
    const rev = book.reversedIds(), list = book.entries.filter(e => e.kind === 'beli' && !e.reversalOf).reverse(), debts = book.outstanding('2-1100');
    const ym = today().slice(0, 7), live = list.filter(e => !rev.has(e.id)), total = e => sum(e.lines, l => l.c);
    return html`<div class="page">
      <div class="bar"><div><button class="btn" data-act="contactForm" data-kind="pemasok">Tambah pemasok</button></div><button class="btn main" data-act="buyForm">${icon('plus')}Catat pembelian</button></div>
      <div class="stats">${stat('Pembelian bulan ini', rp(sum(live.filter(e => e.date.startsWith(ym)), total)))}${stat('Utang ke pemasok', rp(sum(debts, o => o.amount)))}</div>
      <section class="card"><h2>Utang belum lunas</h2>${table(html`<th>Pemasok</th><th class="opt">Sejak</th><th class="n">Sisa utang</th><th></th>`,
        debts.map(o => html`<tr><td>${book.contact(o.contactId)?.name || 'Jurnal manual'}<small>${o.memo}</small></td><td class="opt">${dt(o.date)}</td><td class="n">${rp(o.amount)}</td><td class="n">${o.amount > 0 ? html`<button class="btn sm" data-act="settle" data-arg="${o.ref}" data-acc="2-1100">Bayar</button>` : ''}</td></tr>`), 'Tidak ada utang.')}</section>
      <section class="card"><h2>Riwayat pembelian</h2>${table(html`<th>Pembelian</th><th class="opt">Tanggal</th><th class="opt">Asal</th><th class="n">Nilai</th><th class="opt">Pembayaran</th>`,
        list.slice(0, 60).map(e => { const c = book.contact(e.contactId); return html`<tr class="${rev.has(e.id) ? 'void' : ''}"><td><button class="link" data-act="entry" data-arg="${e.id}">${e.memo}</button><small>${c?.name || ''}${rev.has(e.id) ? ' · dibatalkan' : ''}</small></td><td class="opt">${dt(e.date)}</td><td class="opt">${c?.detail || ''}</td><td class="n">${rp(total(e))}</td><td class="opt">${ACC[e.lines.find(l => l.c).acc].name}</td></tr>`; }))}</section></div>`;
  };

  /* ───────── operasional ───────── */
  const monthSelect = (key, months, extra = []) => html`<select data-ui="${key}" aria-label="Periode">${[...months.map(m => [m, month(m)]), ...extra].map(([v, l]) => html`<option value="${v}" ${ui[key] === v ? 'selected' : ''}>${l}</option>`)}</select>`;
  const recentMonths = () => [...new Set([today().slice(0, 7), ui.opsMonth, ...book.months()])].sort().reverse().slice(0, 24);

  views.operasional = tab => {
    const m = ui.opsMonth, bar = action => html`<div class="bar">${tabs('operasional', [['', 'Sewa tempat'], ['gaji', 'Gaji'], ['kas', 'Kas & biaya']], tab)}<div>${action}</div></div>`;
    if (tab === 'gaji') {
      const paid = book.entries.filter(e => e.kind === 'gaji' && e.period === m && !e.reversalOf && !book.reversedIds().has(e.id));
      return html`<div class="page">${bar(html`${monthSelect('opsMonth', recentMonths())}<button class="btn main" data-act="contactForm" data-kind="karyawan">${icon('plus')}Tambah karyawan</button>`)}
        <div class="stats">${stat('Gaji pokok per bulan', rp(sum(staff(), k => k.amount)))}${stat(`Sudah dibayar, ${month(m)}`, rp(sum(paid, e => sum(e.lines, l => l.d))))}</div>
        <section class="card">${table(html`<th>Karyawan</th><th class="opt">Usaha</th><th class="n">Gaji pokok</th><th class="n">${month(m, { month: 'long' })}</th>`,
          staff().map(k => { const e = paid.find(x => x.contactId === k.id); return html`<tr><td><button class="link" data-act="contactForm" data-arg="${k.id}">${k.name}</button><small>${k.detail}</small></td><td class="opt">${UNITS[k.biz]}</td><td class="n">${rp(k.amount)}</td><td class="n">${e ? html`<button class="tag up" data-act="entry" data-arg="${e.id}">${icon('check')}Dibayar</button>` : html`<button class="btn sm" data-act="payroll" data-arg="${k.id}">Bayar gaji</button>`}</td></tr>`; }), 'Belum ada karyawan.')}</section></div>`;
    }
    if (tab === 'kas') {
      const rev = book.reversedIds(), list = book.entries.filter(e => e.kind === 'kas' && e.date.startsWith(m)).reverse(), b = book.balances();
      return html`<div class="page">${bar(html`${monthSelect('opsMonth', recentMonths())}<button class="btn main" data-act="cashForm">${icon('plus')}Catat kas & biaya</button>`)}
        <div class="stats">${stat('Kas di tangan', rp(b['1-1100']), b['1-1100'] < 0 ? 'down' : '')}${stat('Bank & QRIS', rp(b['1-1200']), b['1-1200'] < 0 ? 'down' : '')}</div>
        <section class="card">${table(html`<th>Transaksi</th><th class="opt">Tanggal</th><th class="opt">Akun</th><th class="n">Jumlah</th>`,
          list.map(e => html`<tr class="${rev.has(e.id) || e.reversalOf ? 'void' : ''}"><td><button class="link" data-act="entry" data-arg="${e.id}">${e.memo}</button><small>${entryNo(e)}</small></td><td class="opt">${dt(e.date)}</td><td class="opt">${ACC[e.lines.find(l => l.d).acc].name} ← ${ACC[e.lines.find(l => l.c).acc].name}</td><td class="n">${rp(e.lines[0].d || e.lines[0].c)}</td></tr>`), `Belum ada transaksi di ${month(m)}.`)}</section></div>`;
    }
    const due = book.outstanding('1-1300');
    return html`<div class="page">${bar(html`${monthSelect('opsMonth', recentMonths())}<button class="btn main" data-act="contactForm" data-kind="penyewa">${icon('plus')}Tambah penyewa</button>`)}
      <div class="stats">${stat('Pendapatan sewa per bulan', rp(sum(tenants(), t => t.amount)))}${stat('Belum dibayar penyewa', rp(sum(due, o => o.amount)), due.length ? 'down' : '')}</div>
      <section class="card"><h2>Penyewa tempat</h2>${table(html`<th>Penyewa</th><th class="n">Sewa per bulan</th><th class="n">${month(m, { month: 'long' })}</th>`,
        tenants().map(t => { const o = due.find(x => x.contactId === t.id && x.period === m); return html`<tr><td><button class="link" data-act="contactForm" data-arg="${t.id}">${t.name}</button><small>${t.detail}</small></td><td class="n">${rp(t.amount)}</td><td class="n">${!book.hasPeriod('sewa', t.id, m) ? html`<button class="btn sm" data-act="invoice" data-arg="${t.id}">Buat tagihan</button>` : o ? html`<button class="btn sm" data-act="settle" data-arg="${o.ref}" data-acc="1-1300">Terima bayar</button>` : tag(true, 'Lunas')}</td></tr>`; }), 'Belum ada penyewa.')}</section>
      <section class="card"><h2>Tagihan belum lunas</h2>${table(html`<th>Penyewa</th><th>Bulan</th><th class="n">Sisa</th><th></th>`,
        due.map(o => html`<tr><td>${book.contact(o.contactId)?.name || o.memo}</td><td>${o.period ? month(o.period) : dt(o.date)}</td><td class="n">${rp(o.amount)}</td><td class="n">${o.amount > 0 ? html`<button class="btn sm" data-act="settle" data-arg="${o.ref}" data-acc="1-1300">Terima bayar</button>` : ''}</td></tr>`), 'Semua sewa sudah lunas.')}</section></div>`;
  };

  /* ───────── laporan ───────── */
  function range() {
    const p = ui.period;
    if (p === 'all') return { from: '0000-01-01', to: today(), label: `Semua sampai ${dt(today())}` };
    if (p.length === 4) return { from: p + '-01-01', to: p + '-12-31', label: `Tahun ${p}` };
    return { from: p + '-01', to: monthEnd(p), label: month(p) };
  }
  const REPORTS = [['', 'Laba rugi'], ['neraca', 'Neraca'], ['jurnal', 'Jurnal umum'], ['buku-besar', 'Buku besar'], ['neraca-saldo', 'Neraca saldo'], ['arus-kas', 'Arus kas']];
  const row = (label, cells, cls = '') => html`<tr class="${cls}"><td>${label}</td>${cells}</tr>`;

  const reports = {
    ''(r) {
      const units = Object.keys(UNITS), all = book.income(r), per = units.map(u => book.income({ ...r, biz: u }));
      const line = (label, f, cls) => row(label, html`${cell(f(all))}${per.map(x => cell(f(x)))}`, cls);
      const group = (type, sign = 1) => ACCOUNTS.filter(a => a.type === type && all.acc[a.code]).map(a => line(a.name, x => sign * x.acc[a.code]));
      return html`<section class="card" data-report><div class="x"><table><thead><tr><th>Akun</th><th class="n">Total</th>${units.map(u => html`<th class="n">${UNITS[u]}</th>`)}</tr></thead><tbody>
        ${row('Pendapatan', '', 'group')}${group('pendapatan')}${line('Total pendapatan', x => x.revenue, 'sum')}
        ${row('Harga pokok penjualan', '', 'group')}${group('hpp')}${line('Laba kotor', x => x.gross, 'sum')}
        ${row('Biaya operasional', '', 'group')}${group('beban')}${line('Total biaya', x => x.beban, 'sum')}
        ${line(all.net < 0 ? 'Rugi bersih' : 'Laba bersih', x => x.net, 'grand')}</tbody></table></div>
        <p class="hint" style="margin-top:1.4rem">Angka dalam kurung berarti minus. Kolom Umum berisi biaya bersama yang tidak dibagi ke usaha tertentu.</p></section>`;
    },
    neraca(r) {
      const to = r.to > today() ? today() : r.to, s = book.balanceSheet(to);
      const list = type => ACCOUNTS.filter(a => a.type === type && s.acc[a.code]).map(a => row(a.name, cell(s.acc[a.code])));
      return html`<div data-report class="right"><section class="card balance ${s.diff ? 'down' : 'up'}">${icon(s.diff ? 'warn' : 'check')}<span>${s.diff ? `Selisih ${rp(s.diff)}` : 'Seimbang'} per ${dt(to)}: aset ${rp(s.assets)} = kewajiban + modal ${rp(s.liabilities + s.equity)}</span></section>
        <div class="two"><section class="card"><h2>Aset</h2><table><tbody>${list('aset')}${row('Total aset', cell(s.assets), 'grand')}</tbody></table></section>
        <section class="card"><h2>Kewajiban & modal</h2><table><tbody>${row('Kewajiban', html`<td></td>`, 'group')}${list('kewajiban')}${row('Total kewajiban', cell(s.liabilities), 'sum')}
          ${row('Modal', html`<td></td>`, 'group')}${list('modal')}${s.retained ? row('Laba ditahan tahun lalu', cell(s.retained)) : ''}${row(`Laba berjalan ${to.slice(0, 4)}`, cell(s.current))}${row('Total modal', cell(s.equity), 'sum')}
          ${row('Total kewajiban + modal', cell(s.liabilities + s.equity), 'grand')}</tbody></table></section></div></div>`;
    },
    jurnal(r) {
      const rev = book.reversedIds(), list = book.entries.filter(e => e.date >= r.from && e.date <= r.to).sort((a, b) => a.date < b.date ? 1 : a.date > b.date ? -1 : b.seq - a.seq);
      const shown = list.slice(0, 150), d = sum(list, e => sum(e.lines, l => l.d)), c = sum(list, e => sum(e.lines, l => l.c));
      return html`<section class="card" data-report><div class="bar"><h2>${list.length} transaksi</h2>${tag(d === c, `Debit ${rp(d)} · Kredit ${rp(c)}`)}</div>
        ${table(html`<th>Transaksi & akun</th><th class="opt">Usaha</th><th class="n">Debit</th><th class="n">Kredit</th>`, shown.map(e => html`
          <tr class="group ${rev.has(e.id) || e.reversalOf ? 'void' : ''}"><td colspan="4"><button class="link" data-act="entry" data-arg="${e.id}">${e.memo}</button><small>${dt(e.date)} · ${entryNo(e)} · ${KINDS[e.kind]}${rev.has(e.id) ? ' · dibatalkan' : ''}</small></td></tr>
          ${[...e.lines].sort((a, b) => (b.d > 0) - (a.d > 0)).map(l => html`<tr class="line ${l.c ? 'credit' : ''}"><td class="acc">${l.acc} ${ACC[l.acc].name}</td><td class="opt">${UNITS[l.biz]}</td>${cell(l.d)}${cell(l.c)}</tr>`)}`), 'Tidak ada transaksi pada periode ini.')}
        ${list.length > shown.length ? html`<p class="hint" style="margin-top:1.4rem">Menampilkan 150 transaksi terbaru dari ${list.length}. Pilih satu bulan untuk melihat semuanya.</p>` : ''}</section>`;
    },
    'buku-besar'(r) {
      const l = book.accountLedger(ui.account, r);
      return html`<section class="card" data-report><div class="bar"><h2>${ui.account} ${ACC[ui.account].name}</h2><select data-ui="account" aria-label="Akun">${ACCOUNTS.map(a => html`<option value="${a.code}" ${a.code === ui.account ? 'selected' : ''}>${a.code} ${a.name}</option>`)}</select></div>
        <div class="x"><table><thead><tr><th>Transaksi</th><th class="opt">Tanggal</th><th class="n">Debit</th><th class="n">Kredit</th><th class="n">Saldo</th></tr></thead><tbody>
        <tr class="sum"><td>Saldo awal</td><td class="opt"></td><td></td><td></td>${cell(l.open)}</tr>
        ${l.rows.map(x => html`<tr><td><button class="link" data-act="entry" data-arg="${x.e.id}">${x.e.memo}</button><small>${entryNo(x.e)}</small></td><td class="opt">${dt(x.e.date)}</td>${cell(x.d)}${cell(x.c)}${cell(x.bal)}</tr>`)}
        <tr class="grand"><td>Saldo akhir</td><td class="opt"></td>${cell(sum(l.rows, x => x.d))}${cell(sum(l.rows, x => x.c))}${cell(l.close)}</tr></tbody></table></div></section>`;
    },
    'neraca-saldo'(r) {
      const t = book.trialBalance(r), s = f => sum(t, f), d = s(x => Math.max(0, x.close)), c = s(x => Math.max(0, -x.close));
      return html`<section class="card" data-report><div class="bar"><h2>Saldo semua akun</h2>${tag(d === c, d === c ? 'Debit = kredit' : `Selisih ${rp(d - c)}`)}</div>
        <div class="x"><table><thead><tr><th>Akun</th><th class="n opt">Saldo awal</th><th class="n opt">Mutasi debit</th><th class="n opt">Mutasi kredit</th><th class="n">Saldo debit</th><th class="n">Saldo kredit</th></tr></thead><tbody>
        ${t.map(x => html`<tr><td>${x.name}<small>${x.code}</small></td>${cell(x.open, 'opt')}${cell(x.d, 'opt')}${cell(x.c, 'opt')}${cell(Math.max(0, x.close))}${cell(Math.max(0, -x.close))}</tr>`)}
        <tr class="grand"><td>Total</td>${cell(s(x => x.open), 'opt')}${cell(s(x => x.d), 'opt')}${cell(s(x => x.c), 'opt')}${cell(d)}${cell(c)}</tr></tbody></table></div></section>`;
    },
    'arus-kas'(r) {
      const f = book.cashflow(r), part = (label, o) => html`${row(label, html`<td></td>`, 'group')}${Object.entries(o).map(([k, v]) => row(k, cell(v)))}${row(`Kas bersih ${label.toLowerCase()}`, cell(sum(Object.values(o), v => v)), 'sum')}`;
      return html`<section class="card" data-report><div class="x"><table><thead><tr><th>Arus kas & bank</th><th class="n">Rupiah</th></tr></thead><tbody>${row('Saldo awal', cell(f.open), 'sum')}
        ${part('Operasional', f.operasi)}${part('Investasi', f.investasi)}${part('Pendanaan', f.pendanaan)}${row('Perubahan kas', cell(f.net), 'sum')}${row('Saldo akhir', cell(f.close), 'grand')}</tbody></table></div></section>`;
    },
  };

  views.laporan = tab => {
    if (tab === 'laba-rugi' || !reports[tab]) tab = '';
    const months = [...new Set([today().slice(0, 7), ...book.months()])].sort().reverse(), years = [...new Set(months.map(m => m.slice(0, 4)))], r = range();
    return html`<div class="page"><div class="bar">${tabs('laporan', REPORTS, tab)}<div>${monthSelect('period', months, [...years.map(y => [y, 'Tahun ' + y]), ['all', 'Semua']])}
      ${tab === 'jurnal' ? html`<button class="btn" data-act="journalForm">${icon('plus')}Jurnal manual</button>` : ''}<button class="btn" data-act="csv">Unduh CSV</button><button class="btn opt" data-act="print">Cetak</button></div></div>
      <div class="printhead"><h2>CCM ERP: ${REPORTS.find(x => x[0] === tab)[1]}</h2><p>${r.label}</p></div>${reports[tab](r)}</div>`;
  };

  /* ───────── proyeksi ───────── */
  const SLIDERS = [['volume', 'Penjualan dibanding rata-rata', -80, 50], ['growth', 'Pertumbuhan per bulan', -10, 10], ['cost', 'Kenaikan harga bahan & barang', -20, 50], ['fixed', 'Kenaikan biaya tetap & gaji', -20, 50]];
  const signed = n => (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n) + '%';

  views.proyeksi = () => html`<div class="page">
    <div class="bar"><div class="tabs" role="group" aria-label="Skenario">${Object.entries(SCENARIOS).map(([k, s]) => html`<button data-act="scenario" data-arg="${k}" aria-pressed="${ui.scenario === k}">${s.label}</button>`)}<button data-act="scenario" data-arg="sendiri" aria-pressed="${ui.scenario === 'sendiri'}">Atur sendiri</button></div>
      <select data-ui="horizon" aria-label="Jangka waktu">${[3, 6, 12].map(n => html`<option value="${n}" ${ui.horizon === n ? 'selected' : ''}>${n} bulan ke depan</option>`)}</select></div>
    <div class="proj"><section class="card"><h2>Asumsi</h2><div class="sliders">${SLIDERS.map(([k, l, a, b]) => html`<label class="f"><span>${l}<output id="o-${k}">${signed(ui.params[k])}</output></span><input type="range" min="${a}" max="${b}" step="1" value="${ui.params[k]}" data-slider="${k}"></label>`)}</div></section>
      <div class="right" id="proj-out"></div></div></div>`;

  function drawProjection() {
    const out = $('#proj-out'), base = book.baseline(today()), start = addMonths(today().slice(0, 7), 1), n = ui.horizon;
    const p = project(base, ui.params, n, start), lossless = p.firstLoss === null;
    out.innerHTML = html`<div class="stats">${stat(`Total ${p.total < 0 ? 'rugi' : 'laba'} ${n} bulan`, jt(Math.abs(p.total)), p.total < 0 ? 'down' : 'up')}${stat('Mulai rugi', lossless ? 'Tidak ada' : month(p.firstLoss, { month: 'short', year: 'numeric' }), lossless ? '' : 'down')}
        ${stat('Titik impas penjualan', p.bep === null ? 'Tidak tercapai' : jt(p.bep) + '/bln')}${stat(p.safety < 0 ? 'Penjualan kurang' : 'Batas aman turun', p.safety === null ? '–' : pct(Math.abs(p.safety)), p.safety < 0 ? 'down' : '')}</div>
      <section class="card"><h2>Laba bersih per bulan</h2><div id="chart"></div></section>
      <section class="card"><h2>Rincian per bulan</h2>${table(html`<th>Bulan</th><th class="n">Pendapatan</th><th class="n opt">HPP</th><th class="n opt">Biaya tetap</th><th class="n">Laba bersih</th><th class="n">Perkiraan kas</th>`,
        p.rows.map(r => html`<tr><td>${month(r.ym, { month: 'short', year: 'numeric' })}</td>${cell(r.revenue)}${cell(r.hpp, 'opt')}${cell(r.fixed, 'opt')}${cell(r.net, r.net < 0 ? 'down' : '')}${cell(r.cash, r.cash < 0 ? 'down' : '')}</tr>`))}</section>
      <section class="card"><details><summary>Cara menghitung</summary><ol>
        <li>Dasar angka: ${base.months.length ? `rata-rata ${base.months.map(m => month(m, { month: 'long' })).join(', ')}` : 'laju penjualan bulan berjalan'}. Penjualan ${rp(sum(base.units, u => u.revenue))} dan biaya tetap ${rp(base.fixed)} per bulan.</li>
        <li>Laba = penjualan + sewa masuk (${rp(base.rent)}) − HPP − biaya tetap. HPP naik turun mengikuti penjualan; sewa dan gaji tidak.</li>
        <li>Titik impas = (biaya tetap − sewa masuk) ÷ margin kotor (${pct(p.margin)}). Di bawah angka ini usaha rugi.</li>
        <li>Batas aman = seberapa jauh penjualan boleh turun sebelum mulai rugi.</li>
        <li>Perkiraan kas dimulai dari saldo kas dan bank hari ini. Belum termasuk belanja stok tambahan, pelunasan utang, dan prive.</li></ol></details></section>`;
    drawChart(base, p.rows, n, start);
  }

  function drawChart(base, chosen, n, start) {
    const box = $('#chart'), W = box.clientWidth, u = parseFloat(getComputedStyle(document.documentElement).fontSize) / 10, H = 300 * u;
    const hist = book.months().filter(m => m < start && m !== today().slice(0, 7)).slice(-(n > 6 ? 6 : 4)).map(m => ({ ym: m, ...book.income({ from: m + '-01', to: monthEnd(m) }) }));
    const others = Object.entries(SCENARIOS).filter(([k]) => k !== ui.scenario).map(([, s]) => ({ label: s.label, rows: project(base, s, n, start).rows }));
    const vals = [0, ...hist.map(r => r.net), ...chosen.map(r => r.net), ...others.flatMap(o => o.rows.map(r => r.net))];
    const lo = Math.min(...vals), hi = Math.max(...vals), raw = (hi - lo || 1e6) / 4, mag = 10 ** Math.floor(Math.log10(raw)), step = [1, 2, 5, 10].find(k => k * mag >= raw) * mag;
    const y0 = Math.floor(lo / step) * step, y1 = Math.ceil(hi / step) * step, L = 46 * u, R = 74 * u, T = 14 * u, B = 30 * u, total = hist.length + n;
    const x = i => L + (W - L - R) * (i + .5) / total, y = v => T + (H - T - B) * (y1 - v) / (y1 - y0 || 1), ticks = [];
    for (let v = y0; v <= y1 + 1; v += step) ticks.push(v);
    const line = (rows, off) => rows.map((r, i) => `${i ? 'L' : 'M'}${x(off + i).toFixed(1)},${y(r.net).toFixed(1)}`).join('');
    const joined = hist.length ? [hist.at(-1), ...chosen] : chosen, off = hist.length ? hist.length - 1 : 0, name = SCENARIOS[ui.scenario]?.label || 'Anda';
    // Label ujung garis digeser bila terlalu berdekatan.
    const labels = [{ label: name, y: y(chosen.at(-1).net), main: true }, ...others.map(o => ({ label: o.label, y: y(o.rows.at(-1).net) }))].sort((a, b) => a.y - b.y);
    labels.forEach((l, i) => { if (i) l.y = Math.max(l.y, labels[i - 1].y + 15 * u); });
    const spill = labels.at(-1).y - (H - B); if (spill > 0) labels.forEach(l => { l.y -= spill; });
    const every = Math.ceil(total * 38 * u / (W - L - R)), all = [...hist.map(r => ({ ...r, past: true })), ...chosen];
    box.innerHTML = html`<svg class="chart" viewBox="0 0 ${W} ${H}" height="${H}" role="img" aria-label="Grafik laba bersih tercatat dan proyeksi. Angka lengkap ada di tabel rincian.">
      ${ticks.map(v => html`<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="#fff" stroke-opacity="${v === 0 ? .6 : .13}"/><text x="${L - 8 * u}" y="${y(v) + 4 * u}" text-anchor="end" opacity=".8">${v === 0 ? '0' : short(v).join(' ')}</text>`)}
      ${others.map(o => html`<path class="plan" d="${line(o.rows, hist.length)}" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="1.5" stroke-dasharray="2 5" stroke-linecap="round"/>`)}
      <path class="past" pathLength="1" stroke-dasharray="1" d="${line(hist, 0)}" fill="none" stroke="#fff" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>
      <path class="plan" d="${line(joined, off)}" fill="none" stroke="#fff" stroke-width="2.6" stroke-dasharray="8 6" stroke-linejoin="round"/>
      ${all.map((r, i) => html`<circle cx="${x(i)}" cy="${y(r.net)}" r="${4 * u}" fill="${r.past ? '#fff' : '#17424e'}" stroke="#fff" stroke-width="2"/>${i % every ? '' : html`<text x="${x(i)}" y="${H - 8 * u}" text-anchor="middle" opacity=".85">${month(r.ym, { month: 'short' })}</text>`}`)}
      ${labels.map(l => html`<text x="${W - R + 8 * u}" y="${l.y + 4 * u}" font-weight="${l.main ? 700 : 400}" opacity="${l.main ? 1 : .8}">${l.label}</text>`)}
      ${all.map((r, i) => html`<rect class="hit" tabindex="0" x="${x(i) - (W - L - R) / total / 2}" y="${T}" width="${(W - L - R) / total}" height="${H - T - B}" data-tip="${month(r.ym)}${r.past ? ' (tercatat)' : ' (proyeksi)'}
Laba bersih ${rp(r.net)}${r.past ? '' : others.map(o => `\n${o.label} ${rp(o.rows[i - hist.length].net)}`).join('')}"/>`)}</svg>
      <div class="cap forecast" style="position:static;padding:0"><div class="cap" style="margin:.8rem 0 0"><span class="key">Tercatat</span><span class="key dash-key">Proyeksi ${name}</span></div></div>`;
  }
  afterRender.proyeksi = drawProjection;

  /* ───────── pengaturan ───────── */
  views.pengaturan = () => {
    const checks = book.integrity(), good = checks.every(c => c.ok);
    return html`<div class="page">
      <section class="card"><div class="bar"><h2>Pemeriksaan pembukuan</h2>${tag(good, good ? 'Semua cocok' : 'Ada yang tidak cocok')}</div>
        ${table(html`<th>Pemeriksaan</th><th class="n">Kiri</th><th class="n">Kanan</th><th class="opt">Hasil</th>`, checks.map(c => html`<tr><td>${c.label}</td>${cell(c.a)}${cell(c.b)}<td class="opt">${tag(c.ok, c.ok ? 'Cocok' : 'Selisih')}</td></tr>`))}</section>
      ${store.mode === 'demo' ? html`<section class="card"><h2>Mode demo</h2><p>Semua transaksi, harga, dan nama di sini adalah contoh. Perubahan hanya tersimpan di browser ini.</p><div class="act" style="justify-content:flex-start;margin-top:1.6rem"><button class="btn" data-act="reset">Kembalikan data demo awal</button></div></section>
      <section class="card"><h2>Sambungkan ke Supabase</h2><ol style="padding-left:2rem;display:grid;gap:.8rem"><li>Buat proyek baru di Supabase.</li><li>Jalankan isi <b>supabase/schema.sql</b> di SQL Editor.</li><li>Buat pengguna di Authentication, lalu daftarkan lewat perintah di baris terakhir berkas itu.</li><li>Isi Project URL dan Publishable key di <b>config.js</b>, lalu muat ulang halaman ini.</li></ol></section>`
      : html`<section class="card"><h2>Terhubung ke Supabase</h2><p>Transaksi tersimpan di database dan diperiksa ulang di sana.</p><div class="act" style="justify-content:flex-start;margin-top:1.6rem"><button class="btn" data-act="logout">Keluar</button></div></section>`}</div>`;
  };

  /* ───────── dialog & isian ───────── */
  const money = s => Number(String(s || '').replace(/\D/g, '')) || 0;
  let form = null;

  function openDialog(title, body, wide) {
    dlg.className = wide ? 'wide' : '';
    dlg.innerHTML = html`<div class="dh"><h2 id="dlg-title">${title}</h2><button class="tool" style="animation:none" data-act="close" aria-label="Tutup">${icon('x')}</button></div><div class="db">${body}</div>`;
    if (!dlg.open) { dlg.showModal(); MOTION.dialog(dlg); }
    dlg.scrollTop = 0;
  }

  const options = (list, val) => list.map(([v, l]) => html`<option value="${v}" ${v === val ? 'selected' : ''}>${l}</option>`);
  function control(f, val, extra = '') {
    const v = val ?? f.value ?? '';
    if (f.type === 'select') return html`<select name="${f.name}" ${extra}>${options(f.options, v)}</select>`;
    if (f.type === 'money') return html`<input name="${f.name}" data-money inputmode="numeric" autocomplete="off" value="${v ? id(v) : ''}" placeholder="${f.placeholder || '0'}" ${extra}>`;
    if (f.type === 'num') return html`<input name="${f.name}" type="number" step="any" min="0" inputmode="decimal" value="${v}" placeholder="${f.placeholder || '0'}" ${extra}>`;
    return html`<input name="${f.name}" type="${f.type || 'text'}" value="${v}" placeholder="${f.placeholder || ''}" ${extra}>`;
  }
  const rowLine = f => (v = {}) => html`<div class="rowline">${f.cols.map(c => control(c, v[c.name], html`aria-label="${c.label}"`))}<button type="button" class="rm" data-act="rowDel" aria-label="Hapus baris">${icon('x')}</button></div>`;

  /* fields: {name, label, type: text|date|money|num|select|rows, options, value, hint, full} ; live(values) -> ringkasan */
  function openForm(o) {
    form = o;
    openDialog(o.title, html`<form id="form" class="db" style="padding:0" novalidate>${o.intro ? html`<p class="muted">${o.intro}</p>` : ''}<div class="fields">${o.fields.filter(Boolean).map(f => f.type === 'rows'
      ? html`<div class="full rows" data-rows="${f.name}" style="--cols:${f.widths}"><div class="rowhead">${f.cols.map(c => html`<span>${c.label}</span>`)}</div><div class="rows" data-lines>${(f.value || [{}]).map(rowLine(f))}</div><div><button type="button" class="btn sm" data-act="rowAdd" data-arg="${f.name}">${icon('plus')}Tambah baris</button></div></div>`
      : html`<label class="f ${f.full ? 'full' : ''}">${f.label}${control(f)}${f.hint ? html`<span class="hint">${f.hint}</span>` : ''}</label>`)}</div>
      <div id="live"></div><p class="err" role="alert"></p><div class="act">${o.extra || ''}<button type="button" class="btn" data-act="close">Batal</button><button class="btn main">${o.submit || 'Simpan'}</button></div></form>`, o.wide);
    live();
  }
  const read = (f, el) => f.type === 'money' ? money(el.value) : f.type === 'num' ? Number(el.value) || 0 : el.value.trim();
  function values() {
    const el = $('#form'), out = {};
    for (const f of form.fields.filter(Boolean)) out[f.name] = f.type === 'rows'
      ? $$(`[data-rows="${f.name}"] .rowline`, el).map(r => Object.fromEntries(f.cols.map(c => [c.name, read(c, $(`[name="${c.name}"]`, r))])))
      : read(f, el.elements[f.name]);
    return out;
  }
  const live = () => { if (form?.live && $('#live')) $('#live').innerHTML = put(form.live(values())); };
  const done = msg => { form = null; dlg.close(); render(); toast(msg); };
  const need = (v, msg) => { if (!v) throw new Error(msg); };

  const F = {
    date: () => ({ name: 'date', label: 'Tanggal', type: 'date', value: today() }),
    method: (list = [['tunai', 'Kas (tunai)'], ['bank', 'Bank / QRIS']], value) => ({ name: 'method', label: 'Dibayar lewat', type: 'select', options: list, value }),
  };
  const itemOptions = (...kinds) => book.items.filter(i => i.active && kinds.includes(i.kind)).sort((a, b) => a.name.localeCompare(b.name)).map(i => [i.id, `${i.name} (${i.uom})`]);

  function itemForm(kind, it) {
    const menu = kind === 'menu', food = kind !== 'mainan';
    openForm({
      title: it ? `Ubah ${it.name}` : `Tambah ${kind}`, wide: menu,
      fields: [
        { name: 'name', label: 'Nama', value: it?.name }, { name: 'sku', label: 'Kode (SKU)', value: it?.sku },
        food && !it && { name: 'biz', label: 'Usaha', type: 'select', options: [['nasi', UNITS.nasi], ['booth', UNITS.booth]] },
        !menu && { name: 'uom', label: 'Satuan', value: it?.uom || (food ? 'kg' : 'pcs') },
        kind !== 'bahan' && { name: 'price', label: 'Harga jual', type: 'money', value: it?.price },
        !menu && { name: 'min', label: 'Stok minimum', type: 'num', value: it?.min, hint: 'Muncul pemberitahuan bila stok sampai di angka ini.' },
        !menu && !it && { name: 'qty', label: 'Stok awal (opsional)', type: 'num', hint: 'Hanya untuk barang yang sudah Anda punya sebelum memakai aplikasi.' },
        !menu && !it && { name: 'cost', label: 'Harga modal per satuan', type: 'money' },
        menu && { name: 'recipe', type: 'rows', widths: '2fr 1fr', value: it?.recipe, cols: [{ name: 'itemId', label: 'Bahan', type: 'select', options: itemOptions('bahan') }, { name: 'qty', label: 'Jumlah per porsi', type: 'num' }] },
      ],
      live: menu ? v => html`<p>Modal per porsi: <b>${rp(Math.round(recipeCost({ recipe: v.recipe.filter(r => r.itemId) })))}</b></p>` : null,
      async onSubmit(v) {
        need(v.name && v.sku, 'Nama dan kode wajib diisi.');
        if (book.items.some(x => x.sku.toLowerCase() === v.sku.toLowerCase() && x.id !== it?.id)) throw new Error(`Kode ${v.sku} sudah dipakai.`);
        if (kind !== 'bahan') need(v.price, 'Harga jual belum diisi.');
        if (menu) need(v.recipe.length && v.recipe.every(r => r.itemId && r.qty > 0), 'Isi bahan dan jumlahnya untuk tiap baris resep.');
        if (!menu) need(v.uom, 'Satuan belum diisi.');
        if (v.qty || v.cost) need(v.qty > 0 && v.cost > 0, 'Stok awal perlu jumlah dan harga modal.');
        const r = { recipe: [], ...(it || { id: uid(), kind, active: true, biz: v.biz || 'edu' }), name: v.name, sku: v.sku, uom: menu ? 'porsi' : v.uom, price: v.price || 0, min: v.min || 0 };
        if (menu) r.recipe = v.recipe;
        await saveRow('items', r);
        if (v.qty) await post(b => b.openingStock({ date: today(), itemId: r.id, qty: v.qty, cost: v.cost }));
        done(`${v.name} disimpan`);
      },
    });
  }

  function contactForm(kind, c) {
    const label = { pemasok: 'pemasok', penyewa: 'penyewa', karyawan: 'karyawan' }[kind];
    openForm({
      title: c ? `Ubah ${c.name}` : `Tambah ${label}`,
      fields: [
        { name: 'name', label: 'Nama', value: c?.name },
        kind === 'pemasok' ? { name: 'detail', label: 'Asal', type: 'select', options: [['Jakarta', 'Jakarta'], ['Impor', 'Impor'], ['Lokal', 'Lokal']], value: c?.detail } : { name: 'detail', label: kind === 'penyewa' ? 'Ruangan' : 'Jabatan', value: c?.detail },
        kind === 'karyawan' && { name: 'biz', label: 'Bekerja di', type: 'select', options: Object.entries(UNITS), value: c?.biz },
        kind !== 'pemasok' && { name: 'amount', label: kind === 'penyewa' ? 'Sewa per bulan' : 'Gaji pokok per bulan', type: 'money', value: c?.amount },
        c && { name: 'active', label: 'Status', type: 'select', options: [['ya', 'Aktif'], ['tidak', 'Tidak aktif lagi']] },
      ],
      async onSubmit(v) {
        need(v.name, 'Nama belum diisi.');
        if (kind !== 'pemasok') need(v.amount, 'Jumlah per bulan belum diisi.');
        await saveRow('contacts', { ...(c || { id: uid(), kind }), name: v.name, detail: v.detail, amount: v.amount || 0, biz: kind === 'penyewa' ? 'sewa' : v.biz || 'umum', active: v.active !== 'tidak' });
        done(`${v.name} disimpan`);
      },
    });
  }

  function buyForm() {
    const sup = people('pemasok');
    if (!sup.length) { contactForm('pemasok'); return toast('Tambahkan pemasok dulu'); }
    if (!itemOptions('mainan', 'bahan').length) return toast('Tambahkan barang di menu Stok dulu');
    const calc = v => { const rate = v.currency === 'IDR' ? 1 : v.rate; return { rate, goods: sum(v.items, i => Math.round(i.qty * i.price * rate)) }; };
    openForm({
      title: 'Catat pembelian', wide: true, submit: 'Simpan pembelian',
      fields: [
        F.date(), { name: 'contactId', label: 'Pemasok', type: 'select', options: sup.map(s => [s.id, `${s.name} (${s.detail})`]) },
        { name: 'items', type: 'rows', widths: '2.2fr 1fr 1.3fr', cols: [{ name: 'itemId', label: 'Barang', type: 'select', options: itemOptions('mainan', 'bahan') }, { name: 'qty', label: 'Jumlah', type: 'num', placeholder: 'Jumlah' }, { name: 'price', label: 'Harga per satuan', type: 'num', placeholder: 'Harga satuan' }] },
        { name: 'currency', label: 'Mata uang harga', type: 'select', options: [['IDR', 'Rupiah'], ['CNY', 'Yuan (CNY)'], ['USD', 'Dolar (USD)']] },
        { name: 'rate', label: 'Kurs ke rupiah', type: 'num', placeholder: 'Contoh 2280', hint: 'Diisi hanya bila harga bukan rupiah.' },
        { name: 'extra', label: 'Ongkir + bea masuk (Rp)', type: 'money', hint: 'Dibagi ke harga modal tiap barang.' }, F.method([['tunai', 'Kas (tunai)'], ['bank', 'Bank / transfer'], ['utang', 'Belum dibayar (utang)']]),
      ],
      live: v => { const c = calc(v); return html`<p>Barang ${rp(c.goods)} + ongkir & bea ${rp(v.extra)} = <b>${rp(c.goods + v.extra)}</b></p>`; },
      async onSubmit(v) {
        const { rate } = calc(v);
        need(rate > 0, 'Kurs belum diisi.');
        await post(b => b.purchase({ ...v, rate }));
        done('Pembelian disimpan, stok bertambah');
      },
    });
  }

  function opnameForm(itemId) {
    const list = itemOptions('mainan', 'bahan').filter(([i]) => book.stockOf(i).qty > 0);
    if (!list.length) return toast('Belum ada stok untuk dihitung');
    openForm({
      title: 'Stok opname', intro: 'Masukkan jumlah hasil hitung fisik. Selisihnya otomatis masuk ke biaya Selisih Persediaan.',
      fields: [{ name: 'itemId', label: 'Barang', type: 'select', options: list, value: itemId, full: true }, F.date(), { name: 'actual', label: 'Jumlah fisik', type: 'num', placeholder: 'Hasil hitung' }, { name: 'memo', label: 'Alasan (opsional)', full: true, placeholder: 'Contoh: 3 telur pecah' }],
      live: v => { const s = book.stockOf(v.itemId), typed = $('#form [name=actual]').value !== '', d = r3(v.actual - s.qty); return html`<p>Catatan: <b>${qty(s.qty)} ${book.item(v.itemId).uom}</b>${typed ? html` · Selisih <b class="${d < 0 ? 'down' : ''}">${d > 0 ? '+' : ''}${qty(d)}</b>` : ''}</p>`; },
      async onSubmit(v) { need($('#form [name=actual]').value !== '', 'Jumlah fisik belum diisi.'); await post(b => b.opname(v)); done('Stok disesuaikan'); },
    });
  }

  function entryDialog(entryId) {
    const e = book.entries.find(x => x.id === entryId), rev = book.reversedIds().has(entryId);
    openDialog(e.memo, html`<p class="muted">${dt(e.date)} · ${entryNo(e)} · ${KINDS[e.kind]}${rev ? ' · dibatalkan' : ''}</p>
      ${table(html`<th>Akun</th><th class="n">Debit</th><th class="n">Kredit</th>`, [...e.lines.map(l => html`<tr class="${l.c ? 'credit' : ''}"><td class="acc">${ACC[l.acc].name}<small>${l.acc} · ${UNITS[l.biz]}</small></td>${cell(l.d)}${cell(l.c)}</tr>`), html`<tr class="grand"><td>Total</td>${cell(sum(e.lines, l => l.d))}${cell(sum(e.lines, l => l.c))}</tr>`])}
      ${e.moves.length ? html`<div><h2>Mutasi stok</h2>${table(html`<th>Barang</th><th class="n">Jumlah</th><th class="n">Nilai</th>`, e.moves.map(m => html`<tr><td>${book.item(m.itemId).name}</td><td class="n">${m.qty > 0 ? '+' : ''}${qty(m.qty)} ${book.item(m.itemId).uom}</td>${cell(m.value)}</tr>`))}</div>` : ''}
      <p class="err" role="alert"></p><div class="act">${rev || e.reversalOf ? '' : html`<button class="btn" data-act="reverse" data-arg="${e.id}">Batalkan transaksi</button>`}<button class="btn main" data-act="close">Tutup</button></div>`);
  }

  /* ───────── aksi ───────── */
  const actions = {
    close: () => { form = null; dlg.close(); },
    quick: () => openDialog('Catat transaksi', html`<div class="menu">${[['go', 'cart', 'Penjualan', '#/kasir'], ['buyForm', 'truck', 'Pembelian barang & bahan'], ['go', 'door', 'Sewa tempat', '#/operasional'], ['go', 'wallet', 'Gaji karyawan', '#/operasional/gaji'], ['cashForm', 'wallet', 'Biaya, modal & kas'], ['opname', 'box', 'Stok opname'], ['journalForm', 'book', 'Jurnal manual']].map(([a, ic, l, arg]) => html`<button class="btn" data-act="${a}" ${arg ? html`data-arg="${arg}"` : ''}>${icon(ic)}${l}</button>`)}</div>`),
    go: h => { dlg.close(); location.hash = h; },
    alerts() {
      const list = alerts();
      openDialog('Pemberitahuan', list.length ? html`<div class="list">${list.map(([t, h]) => html`<button class="btn" data-act="go" data-arg="${h}">${icon('warn')}${t}</button>`)}</div>` : html`<p class="empty">Tidak ada yang perlu ditindaklanjuti.</p>`);
    },
    search() { openDialog('Cari', html`<input type="search" id="q" placeholder="Barang, penyewa, karyawan, atau transaksi" aria-label="Kata kunci"><div class="list" id="found"></div>`); $('#q').focus(); },

    posBiz: k => { ui.posBiz = k; render(); },
    cartAdd(itemId) {
      const n = (ui.cart.get(itemId) || 0) + 1, i = book.item(itemId);
      if (n > available(i)) return toast(`Stok ${i.name} hanya cukup untuk ${available(i)} ${i.uom}`);
      ui.cart.set(itemId, n); drawCart(); MOTION.cart();
    },
    cartDec(itemId) { const n = ui.cart.get(itemId) - 1; if (n > 0) ui.cart.set(itemId, n); else ui.cart.delete(itemId); drawCart(); },
    toCart: () => $('#cart').scrollIntoView({ behavior: 'smooth' }),
    async checkout(_, btn) {
      const paid = money($('#pos-paid')?.value), total = cartTotal(), date = $('#pos-date').value;
      btn.disabled = true;
      try {
        if (ui.pay === 'tunai' && paid && paid < total) throw new Error(`Uang diterima kurang ${rp(total - paid)}.`);
        if (date > today()) throw new Error('Tanggal penjualan belum terjadi.');
        await post(b => b.sale({ date, cart: cartLines(), method: ui.pay }));
        ui.cart.clear(); $('#pos-paid') && ($('#pos-paid').value = '');
        render(); toast(paid && paid > total && ui.pay === 'tunai' ? `Tersimpan. Kembalian ${rp(paid - total)}` : `Penjualan ${rp(total)} tersimpan`);
      } catch (err) { $('#pos-err').textContent = err.message; btn.disabled = false; }
    },

    itemForm: (_, el) => itemForm(el.dataset.kind, book.item(el.dataset.arg)),
    item(itemId) {
      const i = book.item(itemId), s = book.stockOf(itemId); let q = 0;
      const moves = book.entries.flatMap(e => e.moves.filter(m => m.itemId === itemId).map(m => ({ e, m, q: q = r3(q + m.qty) }))).reverse();
      openDialog(i.name, html`${i.kind === 'menu' ? html`<div>${table(html`<th>Bahan</th><th class="n">Per porsi</th><th class="n">Modal</th>`, i.recipe.map(r => html`<tr><td>${book.item(r.itemId).name}</td><td class="n">${qty(r.qty)} ${book.item(r.itemId).uom}</td><td class="n">${rp(Math.round(r.qty * book.avgCost(r.itemId)))}</td></tr>`))}</div><p>Modal ${rp(Math.round(recipeCost(i)))} · Jual ${rp(i.price)}</p>`
        : html`<p>Stok <b>${qty(s.qty)} ${i.uom}</b> · Harga modal ${rp(Math.round(book.avgCost(itemId)))} · Nilai ${rp(s.value)}</p><div><h2>Kartu stok</h2>${table(html`<th>Transaksi</th><th class="n">Masuk / keluar</th><th class="n">Sisa</th>`, moves.slice(0, 40).map(x => html`<tr><td>${x.e.memo}<small>${dt(x.e.date)}</small></td><td class="n">${x.m.qty > 0 ? '+' : ''}${qty(x.m.qty)}</td><td class="n">${qty(x.q)}</td></tr>`), 'Belum ada mutasi.')}</div>${moves.length > 40 ? html`<p class="hint">Menampilkan 40 mutasi terakhir dari ${moves.length}.</p>` : ''}`}
        <div class="act"><button class="btn" data-act="hideItem" data-arg="${i.id}">Berhenti dijual</button>${s.qty > 0 ? html`<button class="btn" data-act="opname" data-arg="${i.id}">Stok opname</button>` : ''}<button class="btn main" data-act="itemForm" data-kind="${i.kind}" data-arg="${i.id}">Ubah</button></div>`, true);
    },
    async hideItem(itemId) {
      const i = book.item(itemId), used = book.items.find(x => x.active && x.recipe.some(r => r.itemId === itemId));
      if (book.stockOf(itemId).qty > 0) return toast('Stoknya masih ada. Habiskan atau nolkan lewat stok opname dulu.');
      if (used) return toast(`Masih dipakai di resep ${used.name}`);
      try { await saveRow('items', { ...i, active: false }); ui.cart.delete(itemId); done(`${i.name} disembunyikan`); } catch (err) { toast(err.message); }
    },
    opname: itemId => opnameForm(itemId),
    buyForm,
    contactForm: (cid, el) => { const c = book.contact(cid); contactForm(c?.kind || el.dataset.kind, c); },
    rowAdd: name => { const f = form.fields.filter(Boolean).find(x => x.name === name); $(`[data-rows="${name}"] [data-lines]`).insertAdjacentHTML('beforeend', rowLine(f)()); live(); },
    rowDel: (_, el) => { const box = el.closest('[data-lines]'); if (box.children.length > 1) el.closest('.rowline').remove(); live(); },

    async invoice(cid, btn) {
      btn.disabled = true;
      const m = ui.opsMonth, date = m === today().slice(0, 7) ? today() : m + '-01';
      try { await post(b => b.rentInvoice({ date, contactId: cid, period: m })); render(); toast('Tagihan sewa dibuat'); } catch (err) { btn.disabled = false; toast(err.message); }
    },
    settle(ref, el) {
      const account = el.dataset.acc, o = book.outstanding(account).find(x => x.ref === ref), rent = account === '1-1300';
      openForm({
        title: `${rent ? 'Terima sewa' : 'Bayar utang'} ${book.contact(o.contactId)?.name || ''}`, intro: `Sisa tagihan ${rp(o.amount)}. Boleh dibayar sebagian.`,
        fields: [F.date(), F.method(undefined, 'bank'), { name: 'amount', label: 'Jumlah', type: 'money', value: o.amount, full: true }],
        async onSubmit(v) { await post(b => b.settle({ ...v, ref, account })); done(rent ? 'Pembayaran sewa diterima' : 'Pembayaran utang disimpan'); },
      });
    },
    payroll(cid) {
      const k = book.contact(cid), period = ui.opsMonth;
      openForm({
        title: `Gaji ${k.name}`, intro: `${month(period)} · gaji pokok ${rp(k.amount)}`, submit: 'Bayar gaji',
        fields: [F.date(), F.method(undefined, 'bank'), { name: 'bonus', label: 'Bonus / lembur', type: 'money' }, { name: 'cut', label: 'Potongan', type: 'money' }],
        live: v => html`<p>Dibayar: <b>${rp(k.amount + v.bonus - v.cut)}</b></p>`,
        async onSubmit(v) { await post(b => b.payroll({ ...v, contactId: cid, period })); done(`Gaji ${k.name} dibayar`); },
      });
    },
    cashForm: () => openForm({
      title: 'Catat kas & biaya',
      fields: [{ name: 'template', label: 'Jenis transaksi', type: 'select', options: Object.entries(TEMPLATES).map(([k, t]) => [k, t[0]]), full: true }, F.date(), { name: 'amount', label: 'Jumlah', type: 'money' }, F.method(), { name: 'biz', label: 'Untuk usaha', type: 'select', options: Object.entries(UNITS), value: 'umum' }, { name: 'memo', label: 'Keterangan (opsional)', full: true }],
      live: v => { const [, d, c] = TEMPLATES[v.template], n = a => a === '$' ? (v.method === 'bank' ? 'Bank & QRIS' : 'Kas') : ACC[a].name; return html`<p class="muted">Debit ${n(d)} · Kredit ${n(c)}</p>`; },
      async onSubmit(v) { need(v.amount, 'Jumlah belum diisi.'); await post(b => b.simple(v)); done('Transaksi disimpan'); },
    }),
    journalForm: () => {
      const col = { name: 'acc', label: 'Akun', type: 'select', options: ACCOUNTS.filter(a => !a.code.startsWith('1-14')).map(a => [a.code, `${a.code} ${a.name}`]) };
      openForm({
        title: 'Jurnal manual', wide: true, intro: 'Untuk transaksi yang belum ada di menu lain. Akun persediaan tidak tersedia di sini supaya stok dan pembukuan tetap cocok.',
        fields: [F.date(), { name: 'memo', label: 'Keterangan' }, { name: 'lines', type: 'rows', widths: '2.4fr 1.2fr 1.2fr', value: [{}, { acc: '1-1200' }], cols: [col, { name: 'd', label: 'Debit', type: 'money', placeholder: 'Debit' }, { name: 'c', label: 'Kredit', type: 'money', placeholder: 'Kredit' }] }],
        live: v => { const d = sum(v.lines, l => l.d), c = sum(v.lines, l => l.c); return html`<div class="bar"><span>Debit <b>${rp(d)}</b> · Kredit <b>${rp(c)}</b></span>${tag(d === c && d > 0, d === c ? (d ? 'Seimbang' : 'Belum diisi') : `Selisih ${rp(Math.abs(d - c))}`)}</div>`; },
        async onSubmit(v) { await post(b => b.manual(v)); done('Jurnal disimpan'); },
      });
    },
    entry: entryDialog,
    async reverse(eid, btn) {
      if (!btn.dataset.sure) { btn.dataset.sure = '1'; btn.textContent = 'Ya, batalkan transaksi ini'; return; }
      btn.disabled = true;
      try { await post(b => b.reversal({ id: eid, date: today() })); done('Transaksi dibatalkan dengan jurnal balik'); } catch (err) { $('.err', dlg).textContent = err.message; btn.disabled = false; }
    },

    scenario(k) { ui.scenario = k; if (SCENARIOS[k]) ui.params = { ...SCENARIOS[k] }; render(); },
    print: () => window.print(),
    csv() {
      const safe = s => /^[=+\-@]/.test(s) && !/^-?\d+$/.test(s) ? "'" + s : s;
      const rows = $$('[data-report] tr').map(tr => $$('th,td', tr).flatMap(c => {
        const small = $('small', c), text = c.dataset.v ?? (small ? [c.firstElementChild === small ? c.firstChild.textContent : c.firstElementChild.textContent, small.textContent].join(' | ') : c.textContent);
        return ['"' + safe(text.trim()).replace(/"/g, '""') + '"', ...Array((c.colSpan || 1) - 1).fill('')];
      }).join(';'));
      const a = document.createElement('a'), tab = route()[1] || 'laba-rugi';
      a.href = URL.createObjectURL(new Blob(['\ufeff' + rows.join('\r\n')], { type: 'text/csv' }));
      a.download = `ccm-erp-${tab}-${ui.period}.csv`; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    },
    async reset(_, btn) {
      if (!btn.dataset.sure) { btn.dataset.sure = '1'; btn.textContent = 'Ya, hapus perubahan saya'; return; }
      store.reset(); book = new Book(await store.load()); ui.cart.clear(); render(); toast('Data demo dikembalikan');
    },
    async logout() { await store.logout(); location.reload(); },
  };

  /* ───────── peristiwa ───────── */
  document.addEventListener('click', e => {
    const el = e.target.closest('[data-act]');
    if (el && !el.disabled) actions[el.dataset.act](el.dataset.arg, el);
    else if (e.target === dlg) actions.close();
  });
  document.addEventListener('input', e => {
    const t = e.target;
    if ('money' in t.dataset) { const v = money(t.value); t.value = v ? id(v) : ''; }
    if (t.dataset.slider) {
      ui.params[t.dataset.slider] = Number(t.value); ui.scenario = 'sendiri';
      $('#o-' + t.dataset.slider).textContent = signed(Number(t.value));
      $$('[data-act=scenario]').forEach(b => b.setAttribute('aria-pressed', b.dataset.arg === 'sendiri'));
      drawProjection();
    }
    if (t.id === 'pos-q') { MOTION.showAll(); const q = t.value.toLowerCase(); $$('.good').forEach(g => { g.hidden = !g.dataset.name.includes(q); }); }
    if (t.id === 'pos-paid') drawChange();
    if (t.id === 'q') {
      const q = t.value.trim().toLowerCase(), hit = s => String(s).toLowerCase().includes(q);
      const found = q.length < 2 ? [] : [
        ...book.items.filter(i => i.active && (hit(i.name) || hit(i.sku))).slice(0, 6).map(i => ['item', i.id, 'box', i.name]),
        ...book.contacts.filter(c => c.active && hit(c.name)).slice(0, 4).map(c => ['contactForm', c.id, 'door', c.name]),
        ...book.entries.filter(x => hit(x.memo) || hit(entryNo(x))).slice(-8).reverse().map(x => ['entry', x.id, 'book', `${x.memo}, ${dt(x.date)}`]),
      ];
      $('#found').innerHTML = put(found.length ? found.map(([a, arg, ic, l]) => html`<button class="btn" data-act="${a}" data-arg="${arg}">${icon(ic)}${l}</button>`) : q.length < 2 ? '' : html`<p class="empty">Tidak ditemukan.</p>`);
    }
    if (t.closest('#form')) live();
  });
  document.addEventListener('change', e => {
    const t = e.target;
    if (t.dataset.ui) { ui[t.dataset.ui] = t.dataset.ui === 'horizon' ? Number(t.value) : t.value; render(); }
    if (t.id === 'pos-pay') { ui.pay = t.value; drawCart(); }
    if (t.dataset.cart) {
      const i = book.item(t.dataset.cart), n = Math.min(Math.floor(Number(t.value) || 0), available(i));
      if (n < Number(t.value)) toast(`Stok ${i.name} hanya cukup untuk ${available(i)} ${i.uom}`);
      if (n > 0) ui.cart.set(i.id, n); else ui.cart.delete(i.id);
      drawCart();
    }
  });
  document.addEventListener('submit', async e => {
    e.preventDefault();
    if (e.target.id !== 'form') return;
    const btn = $('.btn.main', e.target), err = $('.err', e.target);
    btn.disabled = true; err.textContent = '';
    try {
      const v = values();
      if (v.date && v.date > today()) throw new Error('Tanggal transaksi belum terjadi.');
      await form.onSubmit(v);
    } catch (x) { err.textContent = x.message; btn.disabled = false; }
  });

  const tip = $('#tip');
  function showTip(e) {
    const el = e.target.closest?.('[data-tip]');
    tip.hidden = !el;
    if (!el) return;
    tip.textContent = el.dataset.tip;
    const r = el.getBoundingClientRect(), w = tip.offsetWidth, h = tip.offsetHeight;
    tip.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
    tip.style.top = (r.top - h - 8 > 0 ? r.top - h - 8 : r.top + 8) + 'px';
  }
  document.addEventListener('pointerover', showTip);
  document.addEventListener('focusin', showTip);
  document.addEventListener('focusout', () => { tip.hidden = true; });
  view.addEventListener('scroll', () => { tip.hidden = true; }, { passive: true });
  window.addEventListener('hashchange', () => { if (book) render(); });
  window.addEventListener('resize', () => { if (book && route()[0] === 'proyeksi') drawProjection(); });

  /* ───────── mulai ───────── */
  const loadScript = src => new Promise((ok, no) => { const s = document.createElement('script'); s.src = src; s.onload = ok; s.onerror = () => no(new Error('Pustaka Supabase gagal dimuat. Periksa koneksi internet.')); document.head.append(s); });
  const message = (title, text) => { view.innerHTML = html`<div class="login"><section class="card"><h2>${title}</h2><p>${text}</p></section></div>`; };

  async function start() { book = new Book(await store.load()); render(); }

  function login() {
    view.innerHTML = html`<div class="login"><form class="card" id="login"><h2>Masuk ke CCM ERP</h2><label class="f">Email<input type="email" name="email" autocomplete="username" required></label><label class="f">Kata sandi<input type="password" name="password" autocomplete="current-password" required></label><p class="err" role="alert"></p><button class="btn main">Masuk</button></form></div>`;
    $('#login').addEventListener('submit', async e => {
      const f = e.target, btn = $('.btn', f);
      btn.disabled = true;
      try { await store.login(f.elements.email.value, f.elements.password.value); await start(); } catch (err) { $('.err', f).textContent = err.message; btn.disabled = false; }
    });
  }

  (async () => {
    try {
      if (window.CCM_CONFIG?.supabaseUrl) await loadScript('https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2');
      store = ERP.createStore();
      if (store.session && !(await store.session())) return login();
      await start();
    } catch (err) { message('Data tidak bisa dimuat', err.message); }
  })();
})();
