// Jalankan: node --test
const test = require('node:test');
const assert = require('node:assert/strict');
require('../js/ledger.js');
require('../js/seed.js');
const { Book, project } = globalThis.ERP;

const D = '2026-12-10';
function fixture() {
  const items = [
    { id: 'toy', name: 'Balok', kind: 'mainan', biz: 'edu', uom: 'pcs', price: 100000, recipe: [] },
    { id: 'toy2', name: 'Puzzle', kind: 'mainan', biz: 'edu', uom: 'pcs', price: 50000, recipe: [] },
    { id: 'egg', name: 'Telur', kind: 'bahan', biz: 'nasi', uom: 'butir', price: 0, recipe: [] },
    { id: 'menu', name: 'Nasi Telur', kind: 'menu', biz: 'nasi', uom: 'porsi', price: 20000, recipe: [{ itemId: 'egg', qty: 2 }] },
  ];
  const contacts = [
    { id: 's', kind: 'pemasok', name: 'Pemasok' },
    { id: 't', kind: 'penyewa', name: 'Creativkids', amount: 2500000, biz: 'sewa' },
    { id: 'k', kind: 'karyawan', name: 'Barista', amount: 2000000, biz: 'booth' },
  ];
  const b = new Book({ items, contacts });
  b.add(b.simple({ date: D, template: 'modal', amount: 50000000 }));
  return b;
}
const buy = (b, itemId, qty, price, method = 'tunai', o = {}) =>
  b.add(b.purchase({ date: D, contactId: 's', items: [{ itemId, qty, price }], method, ...o }));
const healthy = b => b.integrity().forEach(c => assert.ok(c.ok, `${c.label}: ${c.a} vs ${c.b}`));

test('harga modal rata-rata bergerak dipakai untuk HPP', () => {
  const b = fixture();
  buy(b, 'toy', 10, 40000); buy(b, 'toy', 10, 60000);
  b.add(b.sale({ date: D, cart: [{ itemId: 'toy', qty: 4, price: 100000 }] }));
  const i = b.income();
  assert.equal(i.revenue, 400000); assert.equal(i.hpp, 200000);
  assert.deepEqual(b.stockOf('toy'), { qty: 16, value: 800000 });
  healthy(b);
});

test('menu memotong bahan sesuai resep', () => {
  const b = fixture();
  buy(b, 'egg', 30, 2000);
  b.add(b.sale({ date: D, method: 'bank', cart: [{ itemId: 'menu', qty: 3, price: 20000 }] }));
  assert.equal(b.stockOf('egg').qty, 24);
  assert.equal(b.balances()['5-2000'], 12000);
  assert.equal(b.balances()['1-1200'], 60000);
  healthy(b);
});

test('impor: ongkir dan bea masuk masuk ke harga modal', () => {
  const b = fixture();
  b.add(b.purchase({ date: D, contactId: 's', method: 'bank', currency: 'CNY', rate: 2000, extra: 100000,
    items: [{ itemId: 'toy', qty: 10, price: 15 }, { itemId: 'toy2', qty: 10, price: 5 }] }));
  assert.equal(b.avgCost('toy'), 37500);
  assert.equal(b.avgCost('toy2'), 12500);
  healthy(b);
});

test('stok kurang dan jurnal timpang ditolak tanpa mengubah buku', () => {
  const b = fixture(), n = b.entries.length;
  assert.throws(() => b.sale({ date: D, cart: [{ itemId: 'toy', qty: 1, price: 1 }] }), /tidak cukup/);
  assert.throws(() => b.add(b.manual({ date: D, memo: 'x', lines: [{ acc: '1-1100', d: 5 }, { acc: '3-1000', c: 4 }] })), /belum sama/);
  assert.throws(() => b.add(b.manual({ date: D, memo: 'x', lines: [{ acc: '1-1400', d: 5 }, { acc: '3-1000', c: 5 }] })), /persediaan/);
  assert.equal(b.entries.length, n);
});

test('sewa: tagih, bayar sebagian, lunas, tidak bisa dobel', () => {
  const b = fixture();
  b.add(b.rentInvoice({ date: D, contactId: 't', period: '2026-12' }));
  assert.throws(() => b.rentInvoice({ date: D, contactId: 't', period: '2026-12' }), /sudah ditagih/);
  const [o] = b.outstanding('1-1300');
  b.add(b.settle({ date: D, ref: o.ref, account: '1-1300', amount: 1000000, method: 'bank' }));
  assert.equal(b.outstanding('1-1300')[0].amount, 1500000);
  assert.throws(() => b.settle({ date: D, ref: o.ref, account: '1-1300', amount: 1500001, method: 'bank' }));
  b.add(b.settle({ date: D, ref: o.ref, account: '1-1300', amount: 1500000, method: 'bank' }));
  assert.equal(b.outstanding('1-1300').length, 0);
  assert.equal(b.income().revenue, 2500000);
  healthy(b);
});

test('pembatalan mengembalikan stok, kas, dan periode', () => {
  const b = fixture();
  const p = buy(b, 'toy', 10, 40000, 'utang');
  const s = b.add(b.sale({ date: D, cart: [{ itemId: 'toy', qty: 4, price: 100000 }] }));
  assert.throws(() => b.add(b.reversal({ id: p.id, date: D })), /tidak cukup/);
  b.add(b.reversal({ id: s.id, date: D }));
  assert.throws(() => b.reversal({ id: s.id, date: D }), /sudah dibatalkan/);
  assert.equal(b.stockOf('toy').qty, 10);
  b.add(b.reversal({ id: p.id, date: D }));
  assert.equal(b.outstanding('2-1100').length, 0);
  assert.equal(b.income().net, 0);
  const g1 = b.add(b.payroll({ date: D, contactId: 'k', period: '2026-12', bonus: 100000, method: 'tunai' }));
  assert.throws(() => b.payroll({ date: D, contactId: 'k', period: '2026-12', method: 'tunai' }), /sudah dibayar/);
  b.add(b.reversal({ id: g1.id, date: D }));
  b.payroll({ date: D, contactId: 'k', period: '2026-12', method: 'tunai' });
  healthy(b);
});

test('utang yang sudah dibayar tidak bisa dibatalkan langsung', () => {
  const b = fixture(), p = buy(b, 'toy', 1, 40000, 'utang');
  const [o] = b.outstanding('2-1100');
  b.add(b.settle({ date: D, ref: o.ref, account: '2-1100', amount: 10000, method: 'tunai' }));
  assert.throws(() => b.reversal({ id: p.id, date: D }), /dibayar sebagian/);
});

test('opname kurang dan lebih', () => {
  const b = fixture(); buy(b, 'egg', 30, 2000);
  b.add(b.opname({ date: D, itemId: 'egg', actual: 25 }));
  assert.equal(b.balances()['6-6000'], 10000);
  b.add(b.opname({ date: D, itemId: 'egg', actual: 26 }));
  assert.equal(b.balances()['6-6000'], 8000);
  healthy(b);
});

test('laba tahun lalu pindah ke laba ditahan', () => {
  const b = fixture();
  b.add(b.simple({ date: '2025-12-31', template: 'masuk', amount: 700 }));
  b.add(b.simple({ date: '2026-01-01', template: 'masuk', amount: 300 }));
  const s = b.balanceSheet('2026-12-31');
  assert.equal(s.retained, 700); assert.equal(s.current, 300); assert.equal(s.diff, 0);
});

test('proyeksi: titik impas menghasilkan laba nol', () => {
  const base = { units: [{ revenue: 10000000, hpp: 4000000 }], rent: 1000000, fixed: 4000000, depreciation: 0, cash: 0 };
  const p = project(base, {}, 3, '2027-01');
  assert.equal(p.rows[0].net, 3000000); assert.equal(p.bep, 5000000); assert.equal(p.safety, .5);
  const at = project(base, { volume: -50 }, 1, '2027-01');
  assert.equal(at.rows[0].net, 0);
  assert.equal(project(base, { volume: -60 }, 1, '2027-01').firstLoss, '2027-01');
});

for (const today of ['2026-12-23', '2026-12-01', '2027-01-31', '2027-03-15']) {
  test(`data demo seimbang di setiap akhir bulan (${today})`, () => {
    const data = globalThis.ERP.demo(today), b = new Book(data);
    healthy(b);
    b.months().forEach(m => {
      const s = b.balanceSheet(globalThis.ERP.monthEnd(m));
      assert.equal(s.diff, 0);
      assert.ok(s.acc['1-1100'] >= 0 && s.acc['1-1200'] >= 0, `kas negatif ${m}: ${s.acc['1-1100']} / ${s.acc['1-1200']}`);
      const f = b.cashflow({ from: m + '-01', to: globalThis.ERP.monthEnd(m) });
      assert.equal(f.close, s.acc['1-1100'] + s.acc['1-1200']);
    });
    assert.ok(data.entries.every(e => e.date <= today));
  });
}
