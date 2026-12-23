-- CCM ERP: skema Supabase.
-- Jalankan sekali di Supabase > SQL Editor pada proyek baru.
--
-- Aturan yang dijaga database, bukan hanya aplikasi:
--   1. Total debit = total kredit untuk setiap entri.
--   2. Stok tidak pernah negatif, dan nilai kartu stok = akun persediaan.
--   3. Entri tidak bisa diubah atau dihapus. Koreksi memakai jurnal balik.
--   4. Hanya pengguna yang terdaftar di tabel members yang bisa membaca atau menulis.

create table public.members (
  user_id uuid primary key references auth.users (id) on delete cascade,
  created_at timestamptz not null default now()
);

create table public.accounts (
  code text primary key,
  name text not null,
  type text not null check (type in ('aset', 'kewajiban', 'modal', 'pendapatan', 'hpp', 'beban'))
);

create table public.items (
  id uuid primary key,
  sku text not null unique,
  name text not null,
  kind text not null check (kind in ('mainan', 'bahan', 'menu')),
  biz text not null check (biz in ('edu', 'nasi', 'booth')),
  uom text not null,
  price bigint not null default 0 check (price >= 0),
  min numeric(14, 3) not null default 0 check (min >= 0),
  recipe jsonb not null default '[]',
  active boolean not null default true,
  created_at timestamptz not null default now(),
  check ((kind = 'mainan') = (biz = 'edu'))
);

create table public.contacts (
  id uuid primary key,
  kind text not null check (kind in ('pemasok', 'penyewa', 'karyawan')),
  name text not null,
  biz text not null default 'umum' check (biz in ('edu', 'nasi', 'booth', 'sewa', 'umum')),
  detail text not null default '',
  amount bigint not null default 0 check (amount >= 0),
  active boolean not null default true,
  created_at timestamptz not null default now()
);

create table public.entries (
  seq bigint generated always as identity unique,
  id uuid primary key,
  kind text not null check (kind in ('jual', 'beli', 'bayar', 'sewa', 'terima', 'gaji', 'kas', 'opname', 'awal', 'manual')),
  date date not null,
  memo text not null,
  contact_id uuid references public.contacts (id),
  period text check (period ~ '^\d{4}-\d{2}$'),
  reversal_of uuid unique references public.entries (id),
  meta jsonb not null default '{}',
  created_by uuid default auth.uid() references auth.users (id),
  created_at timestamptz not null default now()
);

create table public.entry_lines (
  id bigint generated always as identity primary key,
  entry_id uuid not null references public.entries (id),
  acc text not null references public.accounts (code),
  biz text not null check (biz in ('edu', 'nasi', 'booth', 'sewa', 'umum')),
  d bigint not null check (d >= 0),
  c bigint not null check (c >= 0),
  ref uuid,
  check ((d > 0) <> (c > 0))
);

create table public.stock_moves (
  id bigint generated always as identity primary key,
  entry_id uuid not null references public.entries (id),
  item_id uuid not null references public.items (id),
  qty numeric(14, 3) not null,
  value bigint not null
);

create index on public.entries (date);
create index on public.entries (contact_id);
create index on public.entries (created_by);
create index on public.entry_lines (entry_id);
create index on public.entry_lines (acc);
create index on public.stock_moves (entry_id);
create index on public.stock_moves (item_id);

insert into public.accounts (code, name, type) values
  ('1-1100', 'Kas', 'aset'),
  ('1-1200', 'Bank & QRIS', 'aset'),
  ('1-1300', 'Piutang Sewa', 'aset'),
  ('1-1400', 'Persediaan Mainan', 'aset'),
  ('1-1410', 'Persediaan Bahan Nasimura', 'aset'),
  ('1-1420', 'Persediaan Bahan Boothcin', 'aset'),
  ('1-2100', 'Peralatan', 'aset'),
  ('1-2900', 'Akumulasi Penyusutan', 'aset'),
  ('2-1100', 'Utang Usaha', 'kewajiban'),
  ('2-2100', 'Utang Bank', 'kewajiban'),
  ('3-1000', 'Modal Pemilik', 'modal'),
  ('3-2000', 'Prive Pemilik', 'modal'),
  ('4-1000', 'Penjualan Mainan', 'pendapatan'),
  ('4-2000', 'Penjualan Makanan', 'pendapatan'),
  ('4-3000', 'Penjualan Minuman', 'pendapatan'),
  ('4-4000', 'Pendapatan Sewa', 'pendapatan'),
  ('4-9000', 'Pendapatan Lain-lain', 'pendapatan'),
  ('5-1000', 'HPP Mainan', 'hpp'),
  ('5-2000', 'HPP Makanan', 'hpp'),
  ('5-3000', 'HPP Minuman', 'hpp'),
  ('6-1000', 'Beban Gaji', 'beban'),
  ('6-2000', 'Beban Listrik & Air', 'beban'),
  ('6-3000', 'Beban Internet & Telepon', 'beban'),
  ('6-4000', 'Beban Pemasaran', 'beban'),
  ('6-5000', 'Beban Penyusutan', 'beban'),
  ('6-6000', 'Selisih Persediaan', 'beban'),
  ('6-7000', 'Beban Sewa Ruko', 'beban'),
  ('6-8000', 'Beban Perawatan & Kebersihan', 'beban'),
  ('6-9000', 'Beban Lain-lain', 'beban');

-- Fungsi internal: di luar schema public supaya tidak bisa dipanggil lewat API.
create schema if not exists private;
revoke all on schema private from public;
grant usage on schema private to authenticated;

create function private.is_member() returns boolean
language sql stable security definer set search_path = ''
as $$ select exists (select 1 from public.members where user_id = (select auth.uid())) $$;
revoke all on function private.is_member() from public;
grant execute on function private.is_member() to authenticated;

-- Satu-satunya pintu untuk mencatat transaksi. Semua atau tidak sama sekali.
create function public.post_entry(p jsonb) returns bigint
language plpgsql security definer set search_path = ''
as $$
declare
  v_id uuid := (p ->> 'id')::uuid;
  v_seq bigint;
  v_bad text;
begin
  if not private.is_member() then
    raise exception 'Akun Anda belum terdaftar sebagai anggota.' using errcode = '42501';
  end if;

  -- Antre satu per satu supaya dua kasir tidak memakai stok yang sama.
  perform pg_advisory_xact_lock(hashtext('ccm_erp_post_entry'));

  if p ->> 'reversal_of' is null and p ->> 'period' is not null and exists (
    select 1 from public.entries e
    where e.kind = p ->> 'kind' and e.period = p ->> 'period' and e.contact_id = (p ->> 'contact_id')::uuid
      and e.reversal_of is null
      and not exists (select 1 from public.entries r where r.reversal_of = e.id)
  ) then
    raise exception 'Tagihan atau gaji untuk bulan ini sudah dicatat.';
  end if;

  insert into public.entries (id, kind, date, memo, contact_id, period, reversal_of, meta)
  values (v_id, p ->> 'kind', (p ->> 'date')::date, p ->> 'memo', (p ->> 'contact_id')::uuid,
          p ->> 'period', (p ->> 'reversal_of')::uuid, coalesce(p -> 'meta', '{}'))
  returning seq into v_seq;

  insert into public.entry_lines (entry_id, acc, biz, d, c, ref)
  select v_id, l.acc, l.biz, l.d, l.c, l.ref
  from jsonb_to_recordset(p -> 'lines') as l (acc text, biz text, d bigint, c bigint, ref uuid);

  insert into public.stock_moves (entry_id, item_id, qty, value)
  select v_id, m.item_id, m.qty, m.value
  from jsonb_to_recordset(p -> 'moves') as m (item_id uuid, qty numeric, value bigint);

  if (select count(*) < 2 or sum(d) <> sum(c) from public.entry_lines where entry_id = v_id) then
    raise exception 'Debit dan kredit tidak sama.';
  end if;

  select i.name into v_bad
  from public.stock_moves m join public.items i on i.id = m.item_id
  where m.item_id in (select item_id from public.stock_moves where entry_id = v_id)
  group by i.id, i.name
  having sum(m.qty) < 0 or sum(m.value) < 0 or (sum(m.qty) = 0 and sum(m.value) <> 0)
  limit 1;
  if v_bad is not null then
    raise exception 'Stok % tidak cukup.', v_bad;
  end if;

  if exists (
    select 1
    from (select acc, sum(d - c) as v from public.entry_lines
          where entry_id = v_id and acc in ('1-1400', '1-1410', '1-1420') group by acc) l
    full join (select case i.biz when 'edu' then '1-1400' when 'nasi' then '1-1410' else '1-1420' end as acc, sum(m.value) as v
               from public.stock_moves m join public.items i on i.id = m.item_id
               where m.entry_id = v_id group by 1) s using (acc)
    where coalesce(l.v, 0) <> coalesce(s.v, 0)
  ) then
    raise exception 'Nilai mutasi stok tidak sama dengan akun persediaan.';
  end if;

  return v_seq;
end $$;
revoke all on function public.post_entry(jsonb) from public, anon;
grant execute on function public.post_entry(jsonb) to authenticated;

-- Keamanan baris. Tidak ada kebijakan tulis untuk entries, entry_lines, dan stock_moves:
-- ketiganya hanya bisa diisi lewat post_entry.
alter table public.members enable row level security;
alter table public.accounts enable row level security;
alter table public.items enable row level security;
alter table public.contacts enable row level security;
alter table public.entries enable row level security;
alter table public.entry_lines enable row level security;
alter table public.stock_moves enable row level security;

create policy "lihat diri sendiri" on public.members for select to authenticated using (user_id = (select auth.uid()));
create policy "anggota membaca" on public.accounts for select to authenticated using ((select private.is_member()));
create policy "anggota membaca" on public.items for select to authenticated using ((select private.is_member()));
create policy "anggota menambah" on public.items for insert to authenticated with check ((select private.is_member()));
create policy "anggota mengubah" on public.items for update to authenticated using ((select private.is_member())) with check ((select private.is_member()));
create policy "anggota membaca" on public.contacts for select to authenticated using ((select private.is_member()));
create policy "anggota menambah" on public.contacts for insert to authenticated with check ((select private.is_member()));
create policy "anggota mengubah" on public.contacts for update to authenticated using ((select private.is_member())) with check ((select private.is_member()));
create policy "anggota membaca" on public.entries for select to authenticated using ((select private.is_member()));
create policy "anggota membaca" on public.entry_lines for select to authenticated using ((select private.is_member()));
create policy "anggota membaca" on public.stock_moves for select to authenticated using ((select private.is_member()));

revoke all on public.members, public.accounts, public.items, public.contacts, public.entries, public.entry_lines, public.stock_moves from anon, authenticated;
grant select on public.members, public.accounts, public.items, public.contacts, public.entries, public.entry_lines, public.stock_moves to authenticated;
grant insert, update on public.items, public.contacts to authenticated;

-- SETELAH membuat pengguna di Authentication > Users, daftarkan sebagai anggota:
--   insert into public.members (user_id) select id from auth.users where email = 'email-anda@contoh.com';
