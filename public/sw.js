/* Menyimpan halaman kasir supaya tetap terbuka saat internet atau server mati. Halaman lain selalu diambil dari server. */
const PAGES = 'ccm-halaman', FILES = 'ccm-berkas';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(self.clients.claim()));

self.addEventListener('fetch', e => {
  const { request } = e, url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== location.origin) return;
  if (request.mode === 'navigate') e.respondWith(page(request, url));
  else if (/^\/(css|js|img)\//.test(url.pathname)) e.respondWith(file(request));
});

async function page(request, url) {
  const till = url.pathname === '/kasir';
  try {
    const r = await fetch(request);
    if (till && r.ok && !r.redirected) (await caches.open(PAGES)).put('/kasir', r.clone());
    return r;
  } catch {
    const saved = till && await caches.match('/kasir', { cacheName: PAGES });
    return saved || new Response('<!DOCTYPE html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Tidak tersambung</title><body style="font:18px/1.6 system-ui;background:#04121b;color:#fff;padding:3rem"><h1>Tidak tersambung</h1><p>Halaman ini perlu koneksi. <a style="color:#fff" href="/kasir">Buka kasir</a> untuk tetap berjualan.</p>', { status: 503, headers: { 'Content-Type': 'text/html' } });
  }
}

/* Alamat berkas memuat penanda versi (?v=), jadi salinan lama tidak pernah terpakai setelah pembaruan. */
async function file(request) {
  const cache = await caches.open(FILES), saved = await cache.match(request);
  if (saved) return saved;
  const r = await fetch(request);
  if (r.ok) {
    const path = new URL(request.url).pathname;
    for (const k of await cache.keys()) if (new URL(k.url).pathname === path) cache.delete(k);
    cache.put(request, r.clone());
  }
  return r;
}
