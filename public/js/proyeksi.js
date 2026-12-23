/* Penggeser asumsi. Tiap perubahan dihitung ulang mesin Rust di server; di sini hanya digambar. */
(function () {
  'use strict';
  const { $, $$, html, rp, short, toast, api, actions } = CCM;
  const params = { volume: 0, growth: 0, cost: 0, fixed: 0 }, signed = n => (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n) + '%';
  let scenario = 'dasar', presets = {}, chart = null, request, timer, first = true;

  function controls() {
    for (const k in params) { $(`[data-slider=${k}]`).value = params[k]; $('#o-' + k).textContent = signed(params[k]); }
    $$('[data-act=scenario]').forEach(b => b.setAttribute('aria-pressed', b.dataset.arg === scenario));
  }
  async function calculate() {
    request?.abort();
    request = new AbortController();
    try {
      const r = await (await api('/proyeksi/hitung?' + new URLSearchParams({ ...params, bulan: $('#horizon').value, skenario: scenario }), { signal: request.signal })).json();
      presets = r.presets; chart = r.chart;
      const open = $('#proj-out details')?.open;
      $('#proj-out').innerHTML = r.html;
      if (open) $('#proj-out details').open = true;
      draw();
      if (first) { MOTION.chart(); first = false; }
    } catch (e) { if (e.name !== 'AbortError') toast(e.message); }
  }
  const later = () => { clearTimeout(timer); timer = setTimeout(calculate, 90); };

  function draw() {
    const { name, history: hist, chosen, others } = chart, n = chosen.length;
    const box = $('#chart'), W = box.clientWidth, u = parseFloat(getComputedStyle(document.documentElement).fontSize) / 10, H = 300 * u;
    const vals = [0, ...hist.map(r => r.net), ...chosen.map(r => r.net), ...others.flatMap(o => o.net)];
    const lo = Math.min(...vals), hi = Math.max(...vals), raw = (hi - lo || 1e6) / 4, mag = 10 ** Math.floor(Math.log10(raw)), step = [1, 2, 5, 10].find(k => k * mag >= raw) * mag;
    const y0 = Math.floor(lo / step) * step, y1 = Math.ceil(hi / step) * step, L = 52 * u, R = 74 * u, T = 14 * u, B = 30 * u, total = hist.length + n;
    const x = i => L + (W - L - R) * (i + .5) / total, y = v => T + (H - T - B) * (y1 - v) / (y1 - y0 || 1), ticks = [];
    for (let v = y0; v <= y1 + 1; v += step) ticks.push(v);
    const line = (list, off) => list.map((v, i) => `${i ? 'L' : 'M'}${x(off + i).toFixed(1)},${y(v).toFixed(1)}`).join('');
    const past = hist.filter(r => !r.estimate).map(r => r.net), dashed = [...hist.slice(Math.max(0, past.length - 1)).map(r => r.net), ...chosen.map(r => r.net)], plan = chosen.map(r => r.net), all = [...hist.map(r => ({ ...r, past: !r.estimate })), ...chosen];
    // Label ujung garis digeser bila terlalu berdekatan.
    const labels = [{ label: name, y: y(plan.at(-1)), main: true }, ...others.map(o => ({ label: o.label, y: y(o.net.at(-1)) }))].sort((a, b) => a.y - b.y);
    labels.forEach((l, i) => { if (i) l.y = Math.max(l.y, labels[i - 1].y + 15 * u); });
    const spill = labels.at(-1).y - (H - B); if (spill > 0) labels.forEach(l => { l.y -= spill; });
    const every = Math.ceil(total * 38 * u / (W - L - R)), w = (W - L - R) / total;
    box.innerHTML = html`<svg class="chart" viewBox="0 0 ${W} ${H}" height="${H}" role="img" aria-label="Grafik laba bersih tercatat dan proyeksi. Angka lengkap ada di tabel rincian.">
      ${ticks.map(v => html`<line x1="${L}" x2="${W - R}" y1="${y(v)}" y2="${y(v)}" stroke="#fff" stroke-opacity="${v === 0 ? .6 : .13}"/><text x="${L - 8 * u}" y="${y(v) + 4 * u}" text-anchor="end" opacity=".8">${v === 0 ? '0' : short(v)}</text>`)}
      ${others.map(o => html`<path class="plan" d="${line(o.net, hist.length)}" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="1.5" stroke-dasharray="2 5" stroke-linecap="round"/>`)}
      <path class="past" pathLength="1" stroke-dasharray="1" d="${line(past, 0)}" fill="none" stroke="#fff" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>
      <path class="plan" d="${line(dashed, Math.max(0, past.length - 1))}" fill="none" stroke="#fff" stroke-width="2.6" stroke-dasharray="8 6" stroke-linejoin="round"/>
      ${all.map((r, i) => html`<circle cx="${x(i)}" cy="${y(r.net)}" r="${4 * u}" fill="${r.past ? '#fff' : '#17424e'}" stroke="#fff" stroke-width="2"/>${i % every ? '' : html`<text x="${x(i)}" y="${H - 8 * u}" text-anchor="middle" opacity=".85">${r.short}</text>`}`)}
      ${labels.map(l => html`<text x="${W - R + 8 * u}" y="${l.y + 4 * u}" font-weight="${l.main ? 700 : 400}" opacity="${l.main ? 1 : .8}">${l.label}</text>`)}
      ${all.map((r, i) => html`<rect class="hit" tabindex="0" x="${x(i) - w / 2}" y="${T}" width="${w}" height="${H - T - B}" data-tip="${[`${r.ym}${r.past ? ' (tercatat)' : r.estimate ? ' (perkiraan sampai akhir bulan)' : ' (proyeksi)'}`, `Laba bersih ${rp(r.net)}`, ...(i < hist.length ? [] : others.map(o => `${o.label} ${rp(o.net[i - hist.length])}`))].join('\n')}"/>`)}</svg>
      <div class="legend"><span class="key">Tercatat</span><span class="key dash-key">Proyeksi ${name}</span></div>`;
  }

  actions.scenario = k => { scenario = k; Object.assign(params, presets[k]); controls(); calculate(); };
  document.addEventListener('input', e => {
    const k = e.target.dataset.slider;
    if (!k) return;
    params[k] = Number(e.target.value); scenario = 'sendiri';
    controls(); later();
  });
  $('#horizon').addEventListener('change', calculate);
  addEventListener('resize', () => { if (chart) draw(); });
  addEventListener('DOMContentLoaded', calculate);
})();
