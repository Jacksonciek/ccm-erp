/* Kasir. Tiap penjualan disimpan dulu di antrean perangkat, baru dikirim. Bila internet mati di tengah jalan,
 * penjualan yang sama dikirim ulang dengan kunci yang sama dan server hanya mencatatnya sekali. */
(function () {
  'use strict';
  const { $, $$, html, put, icon, rp, money, toast, api, actions, csrf, queue } = CCM;
  const data = JSON.parse($('#pos-data').textContent), items = data.items;
  const cart = new Map();
  let pay = 'tunai', biz = '', last = null, busy = false;

  const iso = d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  // crypto.randomUUID hanya ada di HTTPS atau localhost, sedangkan tablet kasir sering membuka lewat alamat Wi-Fi toko.
  function uuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = b[6] & 15 | 64; b[8] = b[8] & 63 | 128;
    return [...b].map(x => x.toString(16).padStart(2, '0')).join('').replace(/(.{8})(.{4})(.{4})(.{4})(.{12})/, '$1-$2-$3-$4-$5');
  }
  const save = list => localStorage.setItem('ccm-antrean', JSON.stringify(list));
  const drop = key => save(queue().filter(s => s.key !== key));

  /* ───────── stok & keranjang ───────── */
  const waiting = i => queue().filter(s => !s.error).flatMap(s => s.cart).filter(c => c.item_id === Number(i)).reduce((n, c) => n + c.qty, 0);
  const available = i => Math.max(0, items[i].stock - waiting(i));
  const lines = () => [...cart].map(([i, qty]) => ({ item_id: Number(i), qty, price: items[i].price }));
  const gross = () => lines().reduce((n, c) => n + c.qty * c.price, 0);
  const discount = () => money($('#pos-discount')?.value);
  const total = () => gross() - discount();

  function drawStock() {
    $$('.good').forEach(g => { const n = available(g.dataset.arg); g.disabled = !n; $('[data-stock]', g).textContent = n ? `${n.toLocaleString('id-ID')} ${items[g.dataset.arg].uom}` : 'Habis'; });
  }
  function drawCart() {
    const keep = { date: $('#pos-date')?.value || iso(new Date()), paid: $('#pos-paid')?.value || '', discount: $('#pos-discount')?.value || '' };
    $('#cart').innerHTML = html`<h2>Keranjang</h2>${cart.size ? html`<ul>${lines().map(c => { const i = items[c.item_id]; return html`<li><div><b>${i.name}</b><div class="muted">${rp(c.qty * c.price)}</div></div><div class="qty">
        <button data-act="cartDec" data-arg="${c.item_id}" aria-label="Kurangi ${i.name}">${icon('minus')}</button>
        <input type="number" min="0" inputmode="numeric" value="${c.qty}" data-cart="${c.item_id}" aria-label="Jumlah ${i.name}">
        <button data-act="cartAdd" data-arg="${c.item_id}" aria-label="Tambah ${i.name}">${icon('plus')}</button></div></li>`; })}</ul>` : html`<p class="empty">Pilih barang atau menu untuk mulai.</p>`}
      <div class="fields">${data.manage ? html`<label class="f">Tanggal<input type="date" id="pos-date" value="${keep.date}" max="${iso(new Date())}"></label>` : ''}
        <label class="f">Dibayar dengan<select id="pos-pay"><option value="tunai">Tunai</option><option value="bank" ${pay === 'bank' ? 'selected' : ''}>QRIS / transfer</option></select></label>
        <label class="f">Potongan harga<input id="pos-discount" data-money inputmode="numeric" autocomplete="off" value="${keep.discount}" placeholder="Maks. ${data.discount}%"></label>
        ${pay === 'tunai' ? html`<label class="f ${data.manage ? '' : 'full'}">Uang diterima<input id="pos-paid" data-money inputmode="numeric" autocomplete="off" value="${keep.paid}" placeholder="Opsional"></label>` : ''}</div>
      <div class="total"><span>Total</span><b id="pos-total"></b></div><p id="change" class="muted" hidden></p><p class="err" id="pos-err" role="alert"></p>
      <button class="btn main" style="width:100%" data-act="checkout" ${cart.size && data.open ? '' : 'disabled'}>Simpan penjualan</button>
      ${last ? html`<p style="margin-top:1.2rem"><a class="link" href="/struk/${last}" target="_blank">Cetak struk penjualan terakhir</a></p>` : ''}
      ${data.manage ? html`<p class="hint" style="margin-top:1.2rem">Untuk rekap harian, isi total jumlah terjual per barang lalu pilih tanggalnya.</p>` : ''}`;
    $('.pos').classList.toggle('has', cart.size > 0);
    drawTotal();
  }
  function drawTotal() {
    const paid = money($('#pos-paid')?.value), t = total();
    $('#pos-total').textContent = rp(t);
    $('#paybar').innerHTML = cart.size ? html`<button class="btn main paybar" data-act="toCart"><span>${lines().reduce((n, c) => n + c.qty, 0)} barang</span><span>${rp(t)}</span></button>` : '';
    $('#change').hidden = !paid || !cart.size;
    $('#change').textContent = paid >= t ? `Kembalian ${rp(paid - t)}` : `Uang kurang ${rp(t - paid)}`;
  }

  /* ───────── antrean ───────── */
  function drawQueue() {
    const list = queue(), el = $('#queue');
    el.hidden = !list.length;
    el.innerHTML = list.length ? html`<div class="bar"><h2>${list.length} penjualan belum terkirim</h2><button class="btn sm" data-act="resend">Kirim sekarang</button></div>
      <p class="muted">Tersimpan di perangkat ini dan dikirim otomatis saat tersambung. Jangan hapus data browser.</p>
      ${list.map(s => html`<div class="bar waiting"><span>${new Date(s.at).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })} · ${rp(s.total)}<small class="down">${s.error || ''}</small></span>${s.error ? html`<button class="btn sm" data-act="discard" data-arg="${s.key}">Buang</button>` : ''}</div>`)}` : '';
    drawStock();
  }

  async function send(sale, again = true) {
    const body = JSON.stringify({ key: sale.key, user: sale.user, date: sale.date, method: sale.method, discount: sale.discount, cart: sale.cart });
    try {
      const r = await (await api('/kasir', { method: 'POST', body, headers: { 'Content-Type': 'application/json' } })).json();
      drop(sale.key);
      for (const k in r.stock) if (items[k]) items[k].stock = r.stock[k];
      return { ok: true, ...r };
    } catch (e) {
      if (e.status === 419 && again) { // halaman lama: ambil token baru lalu ulangi sekali
        try { csrf.content = (await (await api('/kasir/token')).json()).token; return send(sale, false); } catch (x) { return { later: x.message }; }
      }
      return e.status === 422 || e.status === 403 ? { refused: e.message } : { later: e.message };
    }
  }
  async function flush() {
    if (busy) return;
    busy = true;
    try {
      for (const s of queue().filter(x => !x.error)) {
        const r = await send(s);
        if (r.later) break;
        if (r.refused) save(queue().map(x => x.key === s.key ? { ...x, error: r.refused } : x));
        else toast(r.message);
      }
    } finally { busy = false; drawQueue(); }
  }

  Object.assign(actions, {
    posBiz(k, el) { biz = k; $$('[data-act=posBiz]').forEach(b => b.setAttribute('aria-pressed', b === el)); filter(); },
    cartAdd(i) {
      const n = (cart.get(i) || 0) + 1;
      if (n > available(i)) return toast(`Stok ${items[i].name} hanya cukup untuk ${available(i)} ${items[i].uom}`);
      cart.set(i, n); drawCart(); MOTION.cart();
    },
    cartDec(i) { const n = cart.get(i) - 1; if (n > 0) cart.set(i, n); else cart.delete(i); drawCart(); },
    toCart: () => $('#cart').scrollIntoView({ behavior: 'smooth' }),
    resend() { save(queue().map(({ error, ...s }) => s)); flush(); },
    discard(key, el) {
      if (!el.dataset.sure) { el.dataset.sure = '1'; el.textContent = 'Ya, buang penjualan ini'; return; }
      drop(key); drawQueue();
    },
    async checkout(_, btn) {
      const err = $('#pos-err'), paid = money($('#pos-paid')?.value), t = total();
      err.textContent = '';
      if (pay === 'tunai' && paid && paid < t) { err.textContent = `Uang diterima kurang ${rp(t - paid)}.`; return; }
      if (discount() * 100 > gross() * data.discount) { err.textContent = `Potongan paling banyak ${data.discount}% (${rp(Math.floor(gross() * data.discount / 100))}).`; return; }
      const sale = { key: uuid(), user: data.user, date: $('#pos-date')?.value || iso(new Date()), method: pay, discount: discount(), cart: lines(), total: t, at: Date.now() };
      btn.disabled = true; busy = true;
      try { save([...queue(), sale]); } catch { /* penyimpanan penuh atau diblokir: tetap dikirim langsung */ }
      const r = await send(sale);
      busy = false;
      if (r.refused) { drop(sale.key); err.textContent = r.refused; btn.disabled = false; drawQueue(); return; }
      if (r.later && !queue().some(s => s.key === sale.key)) { err.textContent = `${r.later} Penjualan belum tersimpan.`; btn.disabled = false; return; }
      last = r.ok ? r.id : null;
      cart.clear(); ['#pos-paid', '#pos-discount'].forEach(s => { if ($(s)) $(s).value = ''; });
      drawCart(); drawQueue();
      const back = pay === 'tunai' && paid > t ? ` Kembalian ${rp(paid - t)}.` : '';
      toast(r.ok ? `${r.message}.${back}` : `Disimpan di perangkat ini dulu, dikirim saat tersambung.${back}`);
    },
  });

  function filter() {
    MOTION.showAll();
    const q = $('#pos-q').value.toLowerCase();
    $$('.good').forEach(g => { g.hidden = !g.dataset.name.includes(q) || (biz && g.dataset.biz !== biz); });
  }
  document.addEventListener('input', e => {
    if (e.target.id === 'pos-q') filter();
    if (['pos-paid', 'pos-discount'].includes(e.target.id)) drawTotal();
  });
  document.addEventListener('change', e => {
    const t = e.target;
    if (t.id === 'pos-pay') { pay = t.value; drawCart(); }
    if (t.dataset.cart) {
      const i = t.dataset.cart, want = Math.floor(Number(t.value) || 0), n = Math.min(want, available(i));
      if (n < want) toast(`Stok ${items[i].name} hanya cukup untuk ${available(i)} ${items[i].uom}`);
      if (n > 0) cart.set(i, n); else cart.delete(i);
      drawCart();
    }
  });
  // Shift tidak boleh ditutup selagi ada penjualan yang belum masuk catatan: uangnya akan terlihat lebih.
  document.addEventListener('click', e => {
    if (e.target.closest('[data-dialog="/isian/tutupshift"]') && queue().length) { e.stopImmediatePropagation(); toast('Kirim dulu semua penjualan yang belum terkirim'); }
  }, true);

  addEventListener('online', flush);
  setInterval(() => { if (queue().some(s => !s.error)) flush(); }, 20000);
  drawCart(); drawQueue(); flush();
  navigator.serviceWorker?.register('/sw.js').catch(() => {});
})();
