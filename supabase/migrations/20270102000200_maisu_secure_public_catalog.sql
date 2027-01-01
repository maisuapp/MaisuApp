-- Safe public provider projection. No customer contact data or admin notes are exposed.
create table if not exists public.public_provider_profiles(
 user_id uuid primary key references public.profiles(id) on delete cascade,
 business_name text not null, city text not null, category text not null, updated_at timestamptz not null default now()
);
alter table public.public_provider_profiles enable row level security;
revoke all on public.public_provider_profiles from public,anon,authenticated;
grant select on public.public_provider_profiles to anon,authenticated;
create policy public_provider_profiles_read on public.public_provider_profiles for select to anon,authenticated using(true);
create schema if not exists private;
revoke all on schema private from public,anon,authenticated;
create or replace function private.sync_public_provider_profile() returns trigger language plpgsql security definer set search_path='' as $$
begin
 if tg_op='DELETE' then delete from public.public_provider_profiles where user_id=old.user_id;return old;end if;
 if new.status='approved' then
  insert into public.public_provider_profiles(user_id,business_name,city,category,updated_at) values(new.user_id,new.business_name,new.city,new.category,now())
  on conflict(user_id) do update set business_name=excluded.business_name,city=excluded.city,category=excluded.category,updated_at=now();
 else delete from public.public_provider_profiles where user_id=new.user_id;end if;
 return new;
end;$$;
revoke all on function private.sync_public_provider_profile() from public,anon,authenticated;
drop trigger if exists sync_public_provider_profile_trigger on public.provider_applications;
create trigger sync_public_provider_profile_trigger after insert or update of status,business_name,city,category or delete on public.provider_applications for each row execute function private.sync_public_provider_profile();
insert into public.public_provider_profiles(user_id,business_name,city,category,updated_at) select user_id,business_name,city,category,now() from public.provider_applications where status='approved'
on conflict(user_id) do update set business_name=excluded.business_name,city=excluded.city,category=excluded.category,updated_at=now();
drop view if exists public.marketplace_services;
create view public.marketplace_services with(security_invoker=true,security_barrier=true) as
select s.id,s.provider_id,s.service_name,s.category,s.description,s.service_area,s.price_amount,s.price_type,s.delivery_mode,s.created_at,p.business_name as provider_name,p.city as provider_city
from public.provider_services s join public.public_provider_profiles p on p.user_id=s.provider_id where s.status='approved' and s.is_active=true;
revoke all on public.marketplace_services from public,anon,authenticated;grant select on public.marketplace_services to anon,authenticated;
