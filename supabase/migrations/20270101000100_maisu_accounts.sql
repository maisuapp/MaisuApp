-- MaisuApp 2.0: customer and provider account foundation
create table if not exists public.profiles (
  id uuid primary key references auth.users(id) on delete cascade,
  full_name text not null check (char_length(full_name) between 2 and 120),
  phone text,
  account_type text not null default 'customer' check (account_type in ('customer','provider')),
  preferred_language text not null default 'pt' check (preferred_language in ('pt','ja','en')),
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create table if not exists public.provider_applications (
  id uuid primary key default gen_random_uuid(),
  user_id uuid not null unique references public.profiles(id) on delete cascade,
  business_name text not null check (char_length(business_name) between 2 and 160),
  category text not null check (char_length(category) between 2 and 100),
  city text not null check (char_length(city) between 2 and 120),
  description text not null check (char_length(description) between 20 and 3000),
  contact_phone text,
  status text not null default 'pending' check (status in ('pending','approved','rejected','suspended')),
  admin_notes text,
  reviewed_at timestamptz,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index if not exists provider_applications_status_created_idx
  on public.provider_applications(status, created_at desc);

alter table public.profiles enable row level security;
alter table public.provider_applications enable row level security;
grant select, insert on public.profiles to authenticated;
grant update (full_name, phone, preferred_language, updated_at) on public.profiles to authenticated;
grant select, insert on public.provider_applications to authenticated;
grant update (business_name, category, city, description, contact_phone, updated_at) on public.provider_applications to authenticated;

create policy "profiles_select_own" on public.profiles
  for select to authenticated using ((select auth.uid()) = id);
create policy "profiles_insert_own" on public.profiles
  for insert to authenticated with check ((select auth.uid()) = id);
create policy "profiles_update_own" on public.profiles
  for update to authenticated using ((select auth.uid()) = id) with check ((select auth.uid()) = id);
create policy "provider_application_select_own" on public.provider_applications
  for select to authenticated using ((select auth.uid()) = user_id);
create policy "provider_application_insert_own" on public.provider_applications
  for insert to authenticated with check ((select auth.uid()) = user_id and status = 'pending');
create policy "provider_application_update_own_pending" on public.provider_applications
  for update to authenticated using ((select auth.uid()) = user_id and status = 'pending')
  with check ((select auth.uid()) = user_id and status = 'pending');

create or replace function public.handle_new_maisu_user()
returns trigger language plpgsql security definer set search_path = ''
as $$
declare
  v_type text;
  v_name text;
begin
  v_type := case when new.raw_user_meta_data ->> 'account_type' = 'provider' then 'provider' else 'customer' end;
  v_name := coalesce(nullif(trim(new.raw_user_meta_data ->> 'full_name'), ''), 'Novo usuário');
  insert into public.profiles (id, full_name, phone, account_type, preferred_language)
  values (new.id, v_name, nullif(new.raw_user_meta_data ->> 'phone',''), v_type,
    case when new.raw_user_meta_data ->> 'preferred_language' in ('pt','ja','en') then new.raw_user_meta_data ->> 'preferred_language' else 'pt' end)
  on conflict (id) do nothing;
  if v_type = 'provider' then
    insert into public.provider_applications (user_id, business_name, category, city, description, contact_phone)
    values (new.id,
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'business_name'), ''), v_name),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'category'), ''), 'Outros serviços'),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'city'), ''), 'A confirmar'),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'description'), ''), 'Descrição será adicionada posteriormente.'),
      nullif(new.raw_user_meta_data ->> 'phone',''))
    on conflict (user_id) do nothing;
  end if;
  return new;
end;
$$;
revoke all on function public.handle_new_maisu_user() from public, anon, authenticated;

grant update (status, admin_notes, reviewed_at, updated_at) on public.provider_applications to authenticated;
create policy "provider_application_admin_select" on public.provider_applications
  for select to authenticated using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
create policy "provider_application_admin_update" on public.provider_applications
  for update to authenticated using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin')
  with check ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');

drop trigger if exists on_auth_user_created_maisu on auth.users;
create trigger on_auth_user_created_maisu after insert on auth.users
for each row execute function public.handle_new_maisu_user();


-- Partner acquisition attribution (no third-party employee roster import)
alter table public.profiles
  add column if not exists acquisition_source text not null default 'direct',
  add column if not exists campaign_code text;
create index if not exists profiles_campaign_created_idx
  on public.profiles(campaign_code, created_at desc);

create or replace function public.handle_new_maisu_user()
returns trigger language plpgsql security definer set search_path = ''
as $$
declare
  v_type text;
  v_name text;
begin
  v_type := case when new.raw_user_meta_data ->> 'account_type' = 'provider' then 'provider' else 'customer' end;
  v_name := coalesce(nullif(trim(new.raw_user_meta_data ->> 'full_name'), ''), 'Novo usuário');
  insert into public.profiles (id, full_name, phone, account_type, preferred_language, acquisition_source, campaign_code)
  values (
    new.id, v_name, nullif(new.raw_user_meta_data ->> 'phone',''), v_type,
    case when new.raw_user_meta_data ->> 'preferred_language' in ('pt','ja','en') then new.raw_user_meta_data ->> 'preferred_language' else 'pt' end,
    case when new.raw_user_meta_data ->> 'acquisition_source' = 'partner' then 'partner' else 'direct' end,
    nullif(left(trim(coalesce(new.raw_user_meta_data ->> 'campaign_code','')), 80), '')
  ) on conflict (id) do nothing;
  if v_type = 'provider' then
    insert into public.provider_applications (user_id, business_name, category, city, description, contact_phone)
    values (new.id,
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'business_name'), ''), v_name),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'category'), ''), 'Outros serviços'),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'city'), ''), 'A confirmar'),
      coalesce(nullif(trim(new.raw_user_meta_data ->> 'description'), ''), 'Descrição será adicionada posteriormente.'),
      nullif(new.raw_user_meta_data ->> 'phone',''))
    on conflict (user_id) do nothing;
  end if;
  return new;
end;
$$;
revoke all on function public.handle_new_maisu_user() from public, anon, authenticated;


-- Provider catalog: each professional may publish multiple independently reviewed services.
create table if not exists public.provider_services (
 id uuid primary key default gen_random_uuid(),
 provider_id uuid not null references public.profiles(id) on delete cascade,
 service_name text not null check (char_length(service_name) between 2 and 140),
 category text not null check (char_length(category) between 2 and 100),
 description text not null check (char_length(description) between 20 and 2500),
 service_area text not null check (char_length(service_area) between 2 and 160),
 price_amount numeric check (price_amount is null or price_amount >= 0),
 price_type text not null default 'quote' check (price_type in ('fixed','hourly','starting_at','quote')),
 delivery_mode text not null default 'onsite' check (delivery_mode in ('onsite','remote','both')),
 status text not null default 'pending' check (status in ('pending','approved','rejected','suspended')),
 is_active boolean not null default true,
 admin_notes text,
 reviewed_at timestamptz,
 created_at timestamptz not null default now(),
 updated_at timestamptz not null default now()
);
create index if not exists provider_services_owner_created_idx on public.provider_services(provider_id, created_at desc);
create index if not exists provider_services_public_idx on public.provider_services(status, is_active, service_area);
alter table public.provider_services enable row level security;
grant select, insert, delete on public.provider_services to authenticated;
grant update (service_name, category, description, service_area, price_amount, price_type, delivery_mode, is_active, updated_at, status, admin_notes, reviewed_at) on public.provider_services to authenticated;
create policy "provider_services_owner_select" on public.provider_services for select to authenticated using ((select auth.uid()) = provider_id);
create policy "provider_services_owner_insert" on public.provider_services for insert to authenticated with check ((select auth.uid()) = provider_id and status = 'pending');
create policy "provider_services_owner_update" on public.provider_services for update to authenticated using ((select auth.uid()) = provider_id) with check ((select auth.uid()) = provider_id);
create policy "provider_services_owner_delete" on public.provider_services for delete to authenticated using ((select auth.uid()) = provider_id);
create policy "provider_services_admin_select" on public.provider_services for select to authenticated using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
create policy "provider_services_admin_update" on public.provider_services for update to authenticated using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin') with check ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
