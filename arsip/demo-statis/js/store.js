/* Penyimpanan. Dua adaptor dengan antarmuka yang sama:
 *   load() -> {items, contacts, entries} | sync(lastSeq) -> entries baru
 *   post(entry) -> seq | save(tabel, baris)
 * Demo memakai localStorage; Supabase dipakai bila config.js sudah diisi. */
(function (g) {
  'use strict';
  const KEY = 'ccm-erp-demo-v1';

  /* ───────── bentuk data aplikasi <-> baris Supabase ───────── */
  const toRow = e => ({
    id: e.id, kind: e.kind, date: e.date, memo: e.memo, contact_id: e.contactId || null, period: e.period || null,
    reversal_of: e.reversalOf || null, meta: e.meta || {}, lines: e.lines,
    moves: e.moves.map(m => ({ item_id: m.itemId, qty: m.qty, value: m.value })),
  });
  const fromRow = r => ({
    seq: r.seq, id: r.id, kind: r.kind, date: r.date, memo: r.memo, contactId: r.contact_id || undefined, period: r.period || undefined,
    reversalOf: r.reversal_of || undefined, meta: r.meta,
    lines: r.entry_lines.map(l => ({ acc: l.acc, biz: l.biz, d: l.d, c: l.c, ...(l.ref ? { ref: l.ref } : {}) })),
    moves: r.stock_moves.map(m => ({ itemId: m.item_id, qty: Number(m.qty), value: m.value })),
  });

  function demoStore() {
    let data;
    const persist = () => localStorage.setItem(KEY, JSON.stringify(data));
    return {
      mode: 'demo',
      async load() {
        const raw = localStorage.getItem(KEY);
        data = raw ? JSON.parse(raw) : g.ERP.demo();
        if (!raw) persist();
        return structuredClone(data);
      },
      async sync() { return []; },
      async post(e) {
        const seq = data.entries.length + 1;
        data.entries.push({ ...e, seq });
        try { persist(); } catch (err) { data.entries.pop(); throw new Error('Penyimpanan browser penuh. Transaksi tidak tersimpan.'); }
        return seq;
      },
      async save(table, row) {
        const i = data[table].findIndex(x => x.id === row.id);
        if (i < 0) data[table].push(row); else data[table][i] = row;
        persist();
      },
      reset() { localStorage.removeItem(KEY); },
    };
  }

  function supabaseStore({ url, key }) {
    const db = g.supabase.createClient(url, key);
    const ok = ({ data, error }) => { if (error) throw new Error(error.message); return data; };
    // API Supabase membatasi 1000 baris per permintaan, jadi diambil per halaman.
    const all = async make => {
      const out = [];
      for (let i = 0; ; i += 1000) {
        const page = ok(await make().range(i, i + 999));
        out.push(...page);
        if (page.length < 1000) return out;
      }
    };
    const entries = after => all(() => db.from('entries').select('*, entry_lines(*), stock_moves(*)').gt('seq', after).order('seq'))
      .then(rows => rows.map(fromRow));
    const strip = ({ created_at, ...r }) => r;
    return {
      mode: 'supabase',
      async session() { return (await db.auth.getSession()).data.session; },
      async login(email, password) { ok(await db.auth.signInWithPassword({ email, password })); },
      async logout() { await db.auth.signOut(); },
      async load() {
        if (!ok(await db.from('members').select('user_id')).length)
          throw new Error('Akun Anda belum terdaftar di tabel members. Lihat langkah terakhir di supabase/schema.sql.');
        const [items, contacts, list] = await Promise.all([
          all(() => db.from('items').select('*').order('sku')), all(() => db.from('contacts').select('*').order('name').order('id')), entries(0),
        ]);
        return { items: items.map(r => ({ ...strip(r), min: Number(r.min) })), contacts: contacts.map(strip), entries: list };
      },
      sync: entries,
      async post(e) { return ok(await db.rpc('post_entry', { p: toRow(e) })); },
      async save(table, row) { ok(await db.from(table).upsert(row)); },
    };
  }

  const cfg = g.CCM_CONFIG || {};
  g.ERP.rows = { toRow, fromRow };
  g.ERP.createStore = () => (cfg.supabaseUrl && cfg.supabaseKey ? supabaseStore({ url: cfg.supabaseUrl, key: cfg.supabaseKey }) : demoStore());
})(globalThis);
