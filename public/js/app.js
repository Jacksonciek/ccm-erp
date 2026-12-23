/* Perilaku yang dipakai semua halaman: dialog, isian, pencarian, tooltip, CSV.
 * Tidak ada hitungan akuntansi di sini; angka resmi selalu datang dari server. */
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s), $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const dlg = $('#dlg'), view = $('#view'), csrf = $('meta[name=csrf-token]');

  /* ───────── template aman: semua nilai di-escape kecuali hasil html`` ───────── */
  class Raw { constructor(s) { this.s = s; } toString() { return this.s; } }
  const esc = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  const put = v => v instanceof Raw ? v.s : Array.isArray(v) ? v.map(put).join('') : v == null || v === false ? '' : esc(v);
  const html = (s, ...v) => new Raw(s.reduce((a, x, i) => a + put(v[i - 1]) + x));
  const icon = n => html`<svg class="i" aria-hidden="true"><use href="#i-${n}"/></svg>`;

  const id = (n, o) => Math.abs(n).toLocaleString('id-ID', o);
  const neg = n => (n < 0 ? '−' : '');
  const rp = n => `${neg(Math.round(n))}Rp ${id(Math.round(n))}`;
  const short = n => { const a = Math.abs(n), [k, s] = a >= 1e9 ? [1e9, ' M'] : a >= 1e6 ? [1e6, ' jt'] : a >= 1e3 ? [1e3, ' rb'] : [1, '']; return neg(n) + id(n / k, { maximumFractionDigits: 1 }) + s; };
  const money = s => Number(String(s || '').replace(/\D/g, '')) || 0;
  const num = s => Number(String(s || '').trim().replace(',', '.')) || 0;
  const milli = n => (n / 1000).toLocaleString('id-ID', { maximumFractionDigits: 3 });

  let timer;
  function toast(msg) {
    const t = $('#toast');
    t.textContent = msg; t.classList.add('on');
    clearTimeout(timer); timer = setTimeout(() => t.classList.remove('on'), 4200);
  }

  /* ───────── server ───────── */
  class Refused extends Error { constructor(message, status) { super(message); this.status = status; } }
  async function api(url, options = {}) {
    let r;
    try {
      r = await fetch(url, { signal: AbortSignal.timeout(20000), ...options, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf.content, ...options.headers } });
    } catch (e) {
      if (e.name === 'AbortError') throw e;
      throw new Refused('Tidak tersambung ke server. Periksa koneksi lalu coba lagi.', 0);
    }
    if (r.ok) return r;
    const body = await r.json().catch(() => ({}));
    throw new Refused(r.status === 401 || r.status === 419 ? 'Sesi berakhir. Muat ulang halaman lalu masuk lagi.' : r.status === 429 ? 'Terlalu banyak permintaan. Tunggu sebentar.' : body.message && r.status < 500 || r.status === 503 ? body.message : 'Server bermasalah. Coba lagi sebentar lagi.', r.status);
  }

  /* ───────── dialog ───────── */
  function openDialog(content) {
    dlg.replaceChildren(typeof content === 'string' ? document.createRange().createContextualFragment(content) : content);
    dlg.className = $('[data-wide]', dlg) ? 'wide' : '';
    if (!dlg.open) { dlg.showModal(); MOTION.dialog(dlg); }
    dlg.scrollTop = 0;
    live();
    $('[autofocus]', dlg)?.focus();
  }
  async function load(url) {
    try { openDialog(await (await api(url)).text()); } catch (e) { toast(e.message); }
  }

  /* ───────── ringkasan langsung di bawah isian; angka resminya tetap dihitung server ───────── */
  const LIVE = {
    resep: (f, el, d) => html`<p>Modal per porsi: <b>${rp(rows(f).reduce((s, r) => s + num(r.qty) * (d.cost[r.item_id] || 0), 0))}</b></p>`,
    opname(f, el, d) {
      const [now, uom] = d.stock[el.item_id.value] || [0, ''], typed = el.actual.value !== '', diff = Math.round(num(el.actual.value) * 1000) - now;
      return html`<p>Menurut catatan: <b>${milli(now)} ${uom}</b>${typed ? html` · Selisih <b class="${diff < 0 ? 'down' : ''}">${diff > 0 ? '+' : ''}${milli(diff)}</b>` : ''}</p>`;
    },
    retur: f => html`<p>Uang kembali: <b>${rp($$('[data-unit]', f).reduce((s, i) => s + num(i.value) * i.dataset.unit, 0))}</b></p>`,
    beli(f, el) {
      const rate = el.currency.value === 'IDR' ? 1 : num(el.rate.value), goods = rows(f).reduce((s, r) => s + Math.round(num(r.qty) * num(r.price) * rate), 0), extra = money(el.extra.value);
      return html`<p>Barang ${rp(goods)} + ongkir & bea ${rp(extra)} = <b>${rp(goods + extra)}</b></p>`;
    },
    gaji: (f, el, d) => html`<p>Dibayar: <b>${rp(d.base + money(el.bonus.value) - money(el.cut.value))}</b></p>`,
    jurnal(f) {
      const d = rows(f).reduce((s, r) => s + money(r.d), 0), c = rows(f).reduce((s, r) => s + money(r.c), 0), ok = d === c && d > 0;
      return html`<div class="bar"><span>Debit <b>${rp(d)}</b> · Kredit <b>${rp(c)}</b></span><span class="tag ${ok ? 'up' : 'down'}">${icon(ok ? 'check' : 'warn')}${ok ? 'Seimbang' : d === c ? 'Belum diisi' : `Selisih ${rp(Math.abs(d - c))}`}</span></div>`;
    },
  };
  const rows = f => $$('.rowline', f).map(r => Object.fromEntries($$('[name]', r).map(i => [i.name.match(/\[(\w+)\]$/)[1], i.value])));
  function live() {
    const f = $('#form', dlg);
    if (f?.dataset.live) $('#live', f).innerHTML = put(LIVE[f.dataset.live](f, f.elements, JSON.parse(f.dataset.info || '{}')));
  }

  async function submit(f) {
    const btn = $('.btn.main', f), err = $('.err', f);
    btn.disabled = true; err.textContent = '';
    try {
      await api(f.action, { method: 'POST', body: new FormData(f) });
      sessionStorage.setItem('gulir', view.scrollTop);
      location.reload();
    } catch (e) { err.textContent = e.message; btn.disabled = false; }
  }

  function csv(name) {
    const safe = s => /^[=+\-@\t]/.test(s) && !/^-?\d+$/.test(s) ? "'" + s : s;
    const lines = $$('[data-report] tr').map(tr => $$('th,td', tr).flatMap(c => {
      const small = $('small', c), text = c.dataset.v ?? (small ? [c.firstElementChild === small ? c.firstChild.textContent : c.firstElementChild.textContent, small.textContent].join(' | ') : c.textContent);
      return ['"' + safe(text.trim()).replace(/"/g, '""') + '"', ...Array((c.colSpan || 1) - 1).fill('')];
    }).join(';'));
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv' }));
    a.download = name + '.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }

  /* ───────── aksi tombol: data-act="nama" ───────── */
  const actions = {
    close: () => dlg.close(),
    print: () => window.print(),
    csv,
    rowAdd(_, el) {
      const box = $('[data-lines]', el.closest('[data-rows]')), row = box.lastElementChild.cloneNode(true), n = Date.now();
      $$('[name]', row).forEach(i => { i.name = i.name.replace(/\[\d+\]/, `[${n}]`); if (i.tagName === 'INPUT') i.value = ''; });
      box.append(row); live();
    },
    rowDel(_, el) { if (el.closest('[data-lines]').children.length > 1) el.closest('.rowline').remove(); live(); },
  };

  document.addEventListener('click', e => {
    if (e.target === dlg) return dlg.close();
    const el = e.target.closest('[data-act], [data-dialog], [data-template]');
    if (!el || el.disabled) return;
    if (el.dataset.dialog) load(el.dataset.dialog);
    else if (el.dataset.template) openDialog($('#' + el.dataset.template).content.cloneNode(true));
    else actions[el.dataset.act]?.(el.dataset.arg, el);
  });

  let searching;
  document.addEventListener('input', e => {
    const t = e.target;
    if ('money' in t.dataset) { const v = money(t.value); t.value = v ? id(v) : ''; }
    if (t.id === 'q') {
      clearTimeout(searching);
      searching = setTimeout(async () => {
        try { const r = await (await api('/cari?q=' + encodeURIComponent(t.value))).text(); if ($('#found')) $('#found').innerHTML = r; } catch (x) { toast(x.message); }
      }, 180);
    }
    if (t.closest('#form')) live();
  });
  document.addEventListener('change', e => {
    const k = e.target.dataset.query;
    if (!k) return;
    const url = new URL(location.href);
    url.searchParams.set(k, e.target.value); url.searchParams.delete('page');
    location.href = url;
  });
  document.addEventListener('submit', e => {
    if (e.target.id === 'form') { e.preventDefault(); submit(e.target); }
    if (e.target.id === 'keluar') {
      const waiting = CCM.queue().length, err = $('.err', dlg);
      if (waiting && !err.textContent) { e.preventDefault(); err.textContent = `Masih ada ${waiting} penjualan yang belum terkirim dari perangkat ini. Tekan Keluar sekali lagi bila tetap ingin keluar; penjualannya menunggu Anda masuk lagi.`; return; }
      window.caches?.delete('ccm-halaman');
    }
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

  /* ───────── dipakai kasir.js dan proyeksi.js ───────── */
  window.CCM = {
    $, $$, html, put, icon, rp, short, money, toast, api, actions, csrf,
    queue() { try { return JSON.parse(localStorage.getItem('ccm-antrean')) || []; } catch { return []; } },
  };

  const calm = document.documentElement.classList.contains('diam');
  if (calm) { view.classList.remove('enter'); view.scrollTop = sessionStorage.getItem('gulir'); sessionStorage.removeItem('gulir'); }
  if ($('#toast').dataset.flash) toast($('#toast').dataset.flash);
  addEventListener('DOMContentLoaded', () => MOTION.page(!calm));
})();
