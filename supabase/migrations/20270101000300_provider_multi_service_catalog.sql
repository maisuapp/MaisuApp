-- MaisuApp 2.0: one provider account can manage multiple independent service listings.
create table if not exists public.provider_services (
  id uuid primary key default gen_random_uuid(),
  provider_id uuid not null references public.profiles(id) on delete cascade,
  service_name text not null check (char_length(service_name) between 2 and 140),
  category text not null check (char_length(category) between 2 and 100),
  description text not null check (char_length(description) between 20 and 2500),
  service_area text not null check (char_length(service_area) between 2 and 160),
  price_amount numeric(12,2) check (price_amount is null or price_amount >= 0),
  price_type text not null default 'quote' check (price_type in ('fixed','hourly','starting_at','quote')),
  delivery_mode text not null default 'onsite' check (delivery_mode in ('onsite','remote','both')),
  status text not null default 'pending' check (status in ('pending','approved','rejected','suspended')),
  is_active boolean not null default true,
  admin_notes text,
  created_at timestamptz not null default now(),
  updated_at timestamptz not null default now()
);
create index if not exists provider_services_provider_created_idx
  on public.provider_services(provider_id, created_at desc);
create index if not exists provider_services_public_catalog_idx
  on public.provider_services(status, is_active, category);

alter table public.provider_services enable row level security;
grant select on public.provider_services to anon, authenticated;
grant insert, delete on public.provider_services to authenticated;
grant update (service_name, category, description, service_area, price_amount, price_type, delivery_mode, is_active, updated_at)
  on public.provider_services to authenticated;
grant update (status, admin_notes, updated_at) on public.provider_services to authenticated;
revoke update (status, admin_notes) on public.provider_services from authenticated;

create policy "provider_services_public_approved_read"
  on public.provider_services for select to anon, authenticated
  using (status = 'approved' and is_active = true);
create policy "provider_services_owner_read"
  on public.provider_services for select to authenticated
  using (provider_id = (select auth.uid()));
create policy "provider_services_owner_insert"
  on public.provider_services for insert to authenticated
  with check (
    provider_id = (select auth.uid())
    and status = 'pending'
    and exists (
      select 1 from public.provider_applications a
      where a.user_id = (select auth.uid()) and a.status = 'approved'
    )
  );
create policy "provider_services_owner_update"
  on public.provider_services for update to authenticated
  using (provider_id = (select auth.uid()))
  with check (provider_id = (select auth.uid()));
create policy "provider_services_owner_delete"
  on public.provider_services for delete to authenticated
  using (provider_id = (select auth.uid()));
create policy "provider_services_admin_read"
  on public.provider_services for select to authenticated
  using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
create policy "provider_services_admin_update"
  on public.provider_services for update to authenticated
  using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin')
  with check ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');

create or replace function public.mark_provider_service_pending_on_edit()
returns trigger language plpgsql set search_path = ''
as $$
begin
  if row(new.service_name, new.category, new.description, new.service_area,
         new.price_amount, new.price_type, new.delivery_mode)
     is distinct from
     row(old.service_name, old.category, old.description, old.service_area,
         old.price_amount, old.price_type, old.delivery_mode)
     and old.status = 'approved' then
    new.status := 'pending';
  end if;
  new.updated_at := now();
  return new;
end;
$$;
revoke all on function public.mark_provider_service_pending_on_edit() from public, anon, authenticated;
drop trigger if exists provider_service_reapproval on public.provider_services;
create trigger provider_service_reapproval
before update on public.provider_services
for each row execute function public.mark_provider_service_pending_on_edit();
