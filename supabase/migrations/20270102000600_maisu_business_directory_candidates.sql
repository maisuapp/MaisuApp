-- Internal gBizINFO business-directory ingestion queue.
-- Candidate records are never public automatically; human review is required.
create table if not exists public.business_directory_candidates (
  id uuid primary key default gen_random_uuid(),
  corporate_number text not null unique check (corporate_number ~ '^[0-9]{13}$'),
  company_name text not null,
  company_name_en text,
  postal_code text,
  prefecture_code text not null check (prefecture_code in ('31','32','33','34','35')),
  address text not null,
  corporate_status text,
  corporate_type text,
  activity_count integer not null default 0 check (activity_count >= 0),
  source_name text not null default 'gBizINFO',
  source_record_url text not null default 'https://content.info.gbiz.go.jp/api/index.html',
  source_terms_url text not null default 'https://help.info.gbiz.go.jp/hc/ja/articles/4999421139102-API-%E3%83%87%E3%83%BC%E3%82%BF%E3%83%80%E3%82%A6%E3%83%B3%E3%83%AD%E3%83%BC%E3%83%89%E5%88%A9%E7%94%A8%E8%A6%8F%E7%B4%84',
  source_updated_at timestamptz,
  source_collected_at timestamptz not null default now(),
  last_synced_at timestamptz not null default now(),
  source_metadata jsonb not null default '{}'::jsonb,
  review_status text not null default 'pending' check (review_status in ('pending','relevant','not_relevant','needs_enrichment')),
  service_category text,
  review_notes text,
  reviewed_by uuid references auth.users(id) on delete set null,
  reviewed_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);

create index if not exists business_directory_candidates_region_status_idx
  on public.business_directory_candidates(prefecture_code, review_status);
create index if not exists business_directory_candidates_name_idx
  on public.business_directory_candidates using gin (to_tsvector('simple', company_name));
create index if not exists business_directory_candidates_reviewed_by_idx
  on public.business_directory_candidates(reviewed_by);

alter table public.business_directory_candidates enable row level security;
revoke all on table public.business_directory_candidates from anon, authenticated;
grant select, update on table public.business_directory_candidates to authenticated;
grant select, insert, update on table public.business_directory_candidates to service_role;

drop policy if exists business_directory_candidates_admin_read on public.business_directory_candidates;
create policy business_directory_candidates_admin_read
  on public.business_directory_candidates for select to authenticated
  using ((select private.is_admin()));

drop policy if exists business_directory_candidates_admin_update on public.business_directory_candidates;
create policy business_directory_candidates_admin_update
  on public.business_directory_candidates for update to authenticated
  using ((select private.is_admin()))
  with check ((select private.is_admin()));
