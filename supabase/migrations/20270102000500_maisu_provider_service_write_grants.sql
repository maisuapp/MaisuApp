-- Restore authenticated service-owner DML privileges while retaining RLS row isolation.
-- Moderation-only fields remain protected by a trigger because PostgREST requires
-- table-level DML grants for the insert/update endpoints used by the web client.

grant insert, update, delete on table public.provider_services to authenticated;

create or replace function private.guard_provider_service_owner_fields()
returns trigger
language plpgsql
security invoker
set search_path = ''
as $$
begin
  if not private.is_admin() then
    if tg_op = 'INSERT' then
      if new.status <> 'pending'
         or new.admin_notes is not null
         or new.reviewed_at is not null then
        raise exception 'Provider cannot set moderation fields';
      end if;
    elsif tg_op = 'UPDATE' then
      if new.provider_id is distinct from old.provider_id
         or new.status is distinct from old.status
         or new.admin_notes is distinct from old.admin_notes
         or new.reviewed_at is distinct from old.reviewed_at then
        raise exception 'Provider cannot change moderation fields';
      end if;
    end if;
  end if;
  return new;
end;
$$;

drop trigger if exists guard_provider_service_owner_fields on public.provider_services;
create trigger guard_provider_service_owner_fields
before insert or update on public.provider_services
for each row execute function private.guard_provider_service_owner_fields();

revoke all on function private.guard_provider_service_owner_fields() from public, anon, authenticated;
