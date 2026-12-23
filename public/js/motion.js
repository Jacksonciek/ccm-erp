/* Animasi GSAP + ScrollTrigger. Hanya hiasan: aplikasi tetap utuh bila GSAP gagal dimuat.
 * Yang digulir adalah #view, bukan jendela browser. Kartu kaca dianimasikan langsung
 * (bukan pembungkusnya) supaya efek blur dan pembiasannya tidak hilang. */
(function () {
  'use strict';
  const nothing = () => {};
  window.MOTION = { page: nothing, chart: nothing, dialog: nothing, cart: nothing, showAll: nothing };
  if (!window.gsap || !window.ScrollTrigger || matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  gsap.registerPlugin(ScrollTrigger);
  document.documentElement.classList.add('gsap');
  const view = document.querySelector('#view'), bg = document.querySelector('.bg');
  const $$ = (s, el = view) => [...el.querySelectorAll(s)];
  const CLEAR = 'transform,opacity,transition';
  const waiting = new Set();
  let ctx, counters = [], first = true;

  /* Sembunyikan dulu, lalu munculkan berurutan saat masuk layar. */
  function reveal(targets, from, vars = {}) {
    if (!targets.length) return;
    // transition dimatikan sementara: transisi CSS pada transform membuat gerakan GSAP tersendat.
    gsap.set(targets, { transition: 'none', opacity: 0, ...from });
    targets.forEach(t => waiting.add(t));
    ScrollTrigger.batch(targets, {
      scroller: view, start: 'top bottom-=24', once: true, interval: .06,
      onEnter: batch => {
        const els = batch.filter(e => waiting.delete(e));
        if (!els.length) return;
        gsap.to(els, { opacity: 1, x: 0, y: 0, scale: 1, duration: .6, ease: 'power3.out', stagger: { amount: Math.min(.35, els.length * .05) }, clearProps: CLEAR, ...vars });
      },
    });
  }

  /* Angka naik dari nol. Teks akhir dikembalikan persis seperti aslinya. */
  function countUp(el, delay = 0) {
    const node = [...el.childNodes].find(n => n.nodeType === 3 && /\d/.test(n.data));
    const m = node?.data.match(/^(\s*−?(?:Rp )?)([\d.]+(?:,(\d+))?)((?:\s?(?:jt|rb|M|%))?(?:\/bln)?\s*)$/);
    if (!m) return;
    const original = node.data, end = Number(m[2].replace(/\./g, '').replace(',', '.')), digits = m[3]?.length || 0, o = { v: 0 };
    if (!end) return;
    const show = () => { node.data = m[1] + o.v.toLocaleString('id-ID', { minimumFractionDigits: digits, maximumFractionDigits: digits }) + m[4]; };
    counters.push(gsap.to(o, { v: end, duration: 1.1, delay, ease: 'power2.out', onUpdate: show, onComplete: () => { node.data = original; } }));
  }
  const countWhenSeen = (els, delay) => els.forEach(el => ScrollTrigger.create({ trigger: el, scroller: view, start: 'top bottom-=24', once: true, onEnter: () => countUp(el, delay) }));

  function forecast() {
    const el = view.querySelector('.forecast');
    gsap.timeline({ scrollTrigger: { trigger: el, scroller: view, start: 'top bottom-=90', once: true }, defaults: { ease: 'power3.out' } })
      .from($$('.cap', el), { opacity: 0, y: 12, duration: .5 })
      .from($$('.temp', el), { opacity: 0, y: 18, duration: .6, stagger: .07 }, .1)
      .fromTo($$('.wline', el), { strokeDashoffset: 1 }, { strokeDashoffset: 0, duration: 1.4, ease: 'power2.inOut' }, .3)
      .from($$('.wipe', el), { scaleX: 0, transformOrigin: '0 0', duration: 1.3, ease: 'power2.inOut' }, .5)
      .from($$('.days span', el), { opacity: 0, y: 10, duration: .5, stagger: .05 }, .8);
  }

  function dashboard() {
    countWhenSeen($$('.hero .ln:last-child > span'), .6);
    countWhenSeen($$('.big-temp'), .9);
    // Desktop: semua muat satu layar, jadi koreografi masuknya tetap dari CSS sesuai referensi.
    if (!matchMedia('(max-width: 1100px)').matches) { countWhenSeen($$('.card.row .val'), 1.1); return; }
    forecast();
    reveal($$('.card.row'), { y: 36, scale: .96 }, { duration: .7, ease: 'back.out(1.4)' });
    countWhenSeen($$('.card.row .val'), .1);
  }

  function inner() {
    reveal($$('.page > .bar'), { y: 14 }, { duration: .45 });
    reveal($$('.stat'), { y: 26, scale: .96 }, { ease: 'back.out(1.5)' });
    countWhenSeen($$('.stat b'), .1);
    reveal($$('.good'), { y: 22, scale: .95 }, { duration: .45, ease: 'back.out(1.4)' });
    reveal($$('.page section.card'), { y: 34 }, { duration: .7 });
    // Tabel panjang (jurnal) cukup 80 baris pertama supaya gulirannya tetap ringan.
    reveal($$('.page tbody tr').slice(0, 80), { y: 12 }, { duration: .4, delay: .12 });
  }

  function parallax() {
    gsap.set(bg, { yPercent: 0 });
    if (view.scrollHeight - view.clientHeight < 40) return;
    gsap.to(bg, { yPercent: -7, ease: 'none', scrollTrigger: { scroller: view, start: 0, end: 'max', scrub: .6 } });
  }

  function showAll() {
    counters.forEach(t => t.progress(1));
    counters = [];
    if (waiting.size) gsap.set([...waiting], { clearProps: CLEAR });
    waiting.clear();
  }

  function page(fresh) {
    if (ctx) ctx.revert();
    waiting.clear();
    counters = [];
    ctx = gsap.context(() => {
      if (fresh) { if (view.querySelector('.dash')) dashboard(); else inner(); }
      parallax();
    });
    if (!first) return;
    first = false;
    if (document.documentElement.classList.contains('kenal')) return;
    const bell = document.querySelector('.tool:has(b) svg');
    if (bell) gsap.to(bell, { keyframes: { rotation: [0, 16, -13, 9, -5, 0] }, duration: .9, delay: 1.8, transformOrigin: '50% 10%', clearProps: 'transform' });
  }

  function chart() {
    const svg = view.querySelector('.chart');
    if (!svg) return;
    ctx.add(() => {

      gsap.timeline({ scrollTrigger: { trigger: svg, scroller: view, start: 'top bottom-=80', once: true } })
        .fromTo($$('.past', svg), { strokeDashoffset: 1 }, { strokeDashoffset: 0, duration: .8, ease: 'power2.inOut' })
        .from($$('circle', svg), { scale: 0, transformOrigin: '50% 50%', duration: .4, ease: 'back.out(2.5)', stagger: .05 }, .2)
        .from($$('.plan', svg), { opacity: 0, duration: .5, stagger: .1 }, .6);
    });
  }

  function dialog(dlg) {
    gsap.fromTo(dlg, { opacity: 0, y: 28, scale: .94 }, { opacity: 1, y: 0, scale: 1, duration: .45, ease: 'back.out(1.5)', clearProps: 'transform,opacity' });
    const parts = $$('.fields > *, .menu .btn, .list .btn', dlg).slice(0, 16);
    if (parts.length) gsap.fromTo(parts, { transition: 'none', opacity: 0, y: 12 }, { opacity: 1, y: 0, duration: .35, delay: .06, ease: 'power2.out', stagger: .025, clearProps: CLEAR });
  }

  function cart() {
    const els = $$('.total b, .paybar');
    if (els.length) gsap.fromTo(els, { scale: 1.06, transition: 'none' }, { scale: 1, duration: .45, ease: 'elastic.out(1, .5)', transformOrigin: '100% 50%', clearProps: CLEAR, overwrite: true });
  }

  window.addEventListener('beforeprint', showAll);
  window.MOTION = { page, chart, dialog, cart, showAll };
})();
