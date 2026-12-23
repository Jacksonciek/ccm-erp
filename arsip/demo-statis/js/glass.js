/* Liquid Glass: tepi kaca membelokkan latar di belakangnya seperti lensa.
 * Tiap ukuran elemen mendapat peta pembiasan sendiri (feDisplacementMap).
 * Hanya Chromium (Chrome, Edge, Android) yang mendukung filter SVG di backdrop-filter;
 * di Safari dan Firefox kaca tetap tampil dengan blur dan kilau tepi dari CSS. */
(function () {
  'use strict';
  const SELECTOR = '.sidebar, .tool, .chip, .tabs, .dash .card, .stat, .paybar, dialog[open]';
  const chromium = navigator.userAgentData?.brands.some(b => b.brand === 'Chromium');
  if (!chromium || matchMedia('(prefers-reduced-transparency: reduce)').matches) return;

  const NS = 'http://www.w3.org/2000/svg', cache = new Map();
  const svg = document.createElementNS(NS, 'svg');
  svg.setAttribute('width', 0); svg.setAttribute('height', 0); svg.style.position = 'absolute'; svg.setAttribute('aria-hidden', 'true');
  document.body.append(svg);

  /* Merah = geser horizontal, hijau = geser vertikal, 128 = diam. */
  function map(w, h, r, bevel) {
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const ctx = c.getContext('2d'), img = ctx.createImageData(w, h), px = img.data;
    for (let y = 0, i = 0; y < h; y++) for (let x = 0; x < w; x++, i += 4) {
      const cx = x + .5 - w / 2, cy = y + .5 - h / 2, qx = Math.abs(cx) - w / 2 + r, qy = Math.abs(cy) - h / 2 + r;
      const ox = Math.max(qx, 0), oy = Math.max(qy, 0), len = Math.hypot(ox, oy), depth = r - len - Math.min(Math.max(qx, qy), 0);
      let nx = 0, ny = 0;
      if (depth < bevel) {
        const t = 1 - Math.max(depth, 0) / bevel, m = 1 - Math.sqrt(1 - t * t);
        if (len) { nx = ox / len; ny = oy / len; } else if (qx > qy) nx = 1; else ny = 1;
        nx *= -Math.sign(cx) * m; ny *= -Math.sign(cy) * m;
      }
      px[i] = 128 + nx * 127; px[i + 1] = 128 + ny * 127; px[i + 2] = 128; px[i + 3] = 255;
    }
    ctx.putImageData(img, 0, 0);
    return c.toDataURL();
  }

  function lens(w, h, r) {
    const key = `${w}x${h}x${r}`;
    if (!cache.has(key)) {
      const id = 'lens-' + cache.size, bevel = Math.min(26, w / 2, h / 2), f = document.createElementNS(NS, 'filter');
      for (const [k, v] of Object.entries({ id, x: 0, y: 0, width: w, height: h, filterUnits: 'userSpaceOnUse', primitiveUnits: 'userSpaceOnUse', 'color-interpolation-filters': 'sRGB' })) f.setAttribute(k, v);
      f.innerHTML = `<feImage href="${map(w, h, r, bevel)}" x="0" y="0" width="${w}" height="${h}" result="m"/><feDisplacementMap in="SourceGraphic" in2="m" scale="${bevel * 3.2}" xChannelSelector="R" yChannelSelector="G"/>`;
      svg.append(f);
      cache.set(key, id);
    }
    return cache.get(key);
  }

  const sizes = new ResizeObserver(list => list.forEach(({ target: el }) => {
    const w = el.offsetWidth, h = el.offsetHeight;
    if (!w || !h) return;
    const r = Math.round(Math.min(parseFloat(getComputedStyle(el).borderTopLeftRadius) || 0, w / 2, h / 2));
    el.style.backdropFilter = `url(#${lens(w, h, r)}) var(--frost)`;
  }));
  const scan = () => document.querySelectorAll(SELECTOR).forEach(el => { if (!el.dataset.lens) { el.dataset.lens = '1'; sizes.observe(el); } });
  new MutationObserver(scan).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['open'] });
  scan();
})();
