-- MaisuApp Admin Center foundation: admin directory, audit trail, and profile email
create table if not exists public.admin_audit_logs (
  id uuid primary key default gen_random_uuid(),
  actor_user_id uuid not null references auth.users(id) on delete restrict,
  action text not null check (char_length(action) between 2 and 100),
  entity_type text not null check (char_length(entity_type) between 2 and 80),
  entity_id text,
  details jsonb not null default '{}'::jsonb,
  created_at timestamptz not null default now()
);
create index if not exists admin_audit_logs_created_idx on public.admin_audit_logs(created_at desc);
alter table public.admin_audit_logs enable row level security;
grant select, insert on public.admin_audit_logs to authenticated;
create policy "profiles_admin_select" on public.profiles
  for select to authenticated
  using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
create policy "admin_audit_admin_select" on public.admin_audit_logs
  for select to authenticated
  using ((select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin');
create policy "admin_audit_admin_insert" on public.admin_audit_logs
  for insert to authenticated
  with check (
    (select auth.jwt() -> 'app_metadata' ->> 'role') = 'admin'
    and actor_user_id = (select auth.uid())
  );

alter table public.profiles add column if not exists email text;
update public.profiles p set email = u.email from auth.users u where u.id = p.id and p.email is distinct from u.email;
create or replace function public.handle_new_maisu_user()
returns trigger language plpgsql security definer set search_path = ''
as $$
declare
  v_type text;
  v_name text;
begin
  v_type := case when new.raw_user_meta_data ->> 'account_type' = 'provider' then 'provider' else 'customer' end;
  v_name := coalesce(nullif(trim(new.raw_user_meta_data ->> 'full_name'), ''), 'Novo usuário');
  insert into public.profiles (id, full_name, email, phone, account_type, preferred_language)
  values (new.id, v_name, new.email, nullif(new.raw_user_meta_data ->> 'phone',''), v_type,
    case when new.raw_user_meta_data ->> 'preferred_language' in ('pt','ja','en') then new.raw_user_meta_data ->> 'preferred_language' else 'pt' end)
  on conflict (id) do update set email = excluded.email;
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
