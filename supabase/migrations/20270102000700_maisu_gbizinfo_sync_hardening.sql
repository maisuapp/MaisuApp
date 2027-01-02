-- Harden the gBizINFO candidate review path and record sync runs.
-- Candidate source/provenance columns are immutable to authenticated clients.
revoke update on table public.business_directory_candidates from authenticated;
grant select on table public.business_directory_candidates to authenticated;
grant update (review_status, service_category, review_notes)
  on table public.business_directory_candidates to authenticated;

drop policy if exists business_directory_candidates_admin_update on public.business_directory_candidates;
create policy business_directory_candidates_admin_update
  on public.business_directory_candidates for update to authenticated
  using ((select private.is_admin()))
  with check ((select private.is_admin()));

create table if not exists public.gbizinfo_sync_runs (
  id uuid primary key default gen_random_uuid(),
  requested_by uuid references auth.users(id) on delete set null,
  prefectures text[] not null,
  page_number integer not null check (page_number between 1 and 10),
  page_size integer not null check (page_size between 1 and 100),
  status text not null check (status in ('running','completed','partial_failure','failed','timed_out')),
  results jsonb not null default '[]'::jsonb,
  error_summary text,
  started_at timestamptz not null default now(),
  completed_at timestamptz
);
create unique index if not exists gbizinfo_sync_runs_single_running_idx
  on public.gbizinfo_sync_runs ((status)) where status='running';
create index if not exists gbizinfo_sync_runs_started_at_idx
  on public.gbizinfo_sync_runs(started_at desc);
create index if not exists gbizinfo_sync_runs_requested_by_idx
  on public.gbizinfo_sync_runs(requested_by);

alter table public.gbizinfo_sync_runs enable row level security;
revoke all on table public.gbizinfo_sync_runs from anon, authenticated;
grant select, insert, update on table public.gbizinfo_sync_runs to service_role;
grant select on table public.gbizinfo_sync_runs to authenticated;
drop policy if exists gbizinfo_sync_runs_admin_read on public.gbizinfo_sync_runs;
create policy gbizinfo_sync_runs_admin_read
  on public.gbizinfo_sync_runs for select to authenticated
  using ((select private.is_admin()));

create or replace function private.audit_business_directory_candidate_review()
returns trigger
language plpgsql
security invoker
set search_path = ''
as $function$
begin
  if row(new.review_status, new.service_category, new.review_notes)
     is distinct from row(old.review_status, old.service_category, old.review_notes) then
    if auth.uid() is null or not private.is_admin() then
      raise exception 'Administrator access required' using errcode = '42501';
    end if;
    if new.review_status is null or new.review_status not in ('pending','relevant','not_relevant','needs_enrichment') then
      raise exception 'Invalid candidate review status' using errcode = '22023';
    end if;
    if new.review_status = 'relevant' and nullif(btrim(new.service_category), '') is null then
      raise exception 'A service category is required before marking a candidate relevant' using errcode = '22023';
    end if;
    if new.service_category is not null and length(new.service_category) > 120 then
      raise exception 'Service category is too long' using errcode = '22023';
    end if;
    if new.review_notes is not null and length(new.review_notes) > 2000 then
      raise exception 'Review notes are too long' using errcode = '22023';
    end if;

    new.reviewed_by := auth.uid();
    new.reviewed_at := now();
    new.updated_at := now();

    insert into public.admin_audit_logs(actor_user_id, action, entity_type, entity_id, details)
    values (
      auth.uid(),
      'gbizinfo_candidate_reviewed',
      'business_directory_candidate',
      new.id,
      jsonb_build_object(
        'previous_status', old.review_status,
        'review_status', new.review_status,
        'service_category', new.service_category
      )
    );
  end if;
  return new;
end;
$function$;

revoke all on function private.audit_business_directory_candidate_review() from public, anon;
grant execute on function private.audit_business_directory_candidate_review() to authenticated;

drop trigger if exists audit_business_directory_candidate_review on public.business_directory_candidates;
create trigger audit_business_directory_candidate_review
before update on public.business_directory_candidates
for each row execute function private.audit_business_directory_candidate_review();

create or replace function public.review_business_directory_candidate(
  p_candidate_id uuid,
  p_review_status text,
  p_service_category text default null,
  p_review_notes text default null
)
returns void
language plpgsql
security invoker
set search_path = ''
as $function$
begin
  if auth.uid() is null or not private.is_admin() then
    raise exception 'Administrator access required' using errcode = '42501';
  end if;
  update public.business_directory_candidates
  set review_status = p_review_status,
      service_category = nullif(btrim(p_service_category), ''),
      review_notes = nullif(btrim(p_review_notes), '')
  where id = p_candidate_id;
  if not found then
    raise exception 'Candidate not found' using errcode = 'P0002';
  end if;
end;
$function$;

revoke all on function public.review_business_directory_candidate(uuid,text,text,text) from public, anon;
grant execute on function public.review_business_directory_candidate(uuid,text,text,text) to authenticated;
