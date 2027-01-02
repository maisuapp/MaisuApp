-- Least-privilege grants and consolidated RLS policies for marketplace data.
create or replace function private.is_admin() returns boolean language sql stable set search_path='' as $$ select coalesce((select auth.jwt()->'app_metadata'->>'role')='admin',false) $$;
revoke all on function private.is_admin() from public,anon,authenticated;
grant usage on schema private to anon,authenticated;
grant execute on function private.is_admin() to anon,authenticated;

revoke all on public.provider_services from anon,authenticated;
grant select(id,provider_id,service_name,category,description,service_area,price_amount,price_type,delivery_mode,status,is_active,created_at,updated_at,reviewed_at) on public.provider_services to anon,authenticated;
grant insert(provider_id,service_name,category,description,service_area,price_amount,price_type,delivery_mode,status,is_active) on public.provider_services to authenticated;
grant update(service_name,category,description,service_area,price_amount,price_type,delivery_mode,is_active,status,reviewed_at,updated_at) on public.provider_services to authenticated;
grant delete on public.provider_services to authenticated;

drop policy if exists provider_services_admin_read on public.provider_services;
drop policy if exists provider_services_admin_select on public.provider_services;
drop policy if exists provider_services_owner_read on public.provider_services;
drop policy if exists provider_services_owner_select on public.provider_services;
drop policy if exists provider_services_public_approved_read on public.provider_services;
create policy provider_services_read_access on public.provider_services for select to anon,authenticated using((status='approved' and is_active=true) or provider_id=(select auth.uid()) or (select private.is_admin()));
drop policy if exists provider_services_admin_update on public.provider_services;
drop policy if exists provider_services_owner_update on public.provider_services;
create policy provider_services_update_access on public.provider_services for update to authenticated using(provider_id=(select auth.uid()) or (select private.is_admin())) with check(provider_id=(select auth.uid()) or (select private.is_admin()));

drop policy if exists profiles_admin_select on public.profiles;
drop policy if exists profiles_select_own on public.profiles;
create policy profiles_select_access on public.profiles for select to authenticated using(id=(select auth.uid()) or (select private.is_admin()));
drop policy if exists provider_application_admin_select on public.provider_applications;
drop policy if exists provider_application_select_own on public.provider_applications;
create policy provider_application_select_access on public.provider_applications for select to authenticated using(user_id=(select auth.uid()) or (select private.is_admin()));
drop policy if exists provider_application_admin_update on public.provider_applications;
drop policy if exists provider_application_update_own_pending on public.provider_applications;
create policy provider_application_update_access on public.provider_applications for update to authenticated using((user_id=(select auth.uid()) and status='pending') or (select private.is_admin())) with check((user_id=(select auth.uid()) and status='pending') or (select private.is_admin()));

drop policy if exists admin_audit_admin_insert on public.admin_audit_logs;
create policy admin_audit_admin_insert on public.admin_audit_logs for insert to authenticated with check((select private.is_admin()) and actor_user_id=(select auth.uid()));
drop policy if exists admin_audit_admin_select on public.admin_audit_logs;
create policy admin_audit_admin_select on public.admin_audit_logs for select to authenticated using((select private.is_admin()));

drop policy if exists service_requests_participant_select on public.service_requests;
create policy service_requests_participant_select on public.service_requests for select to authenticated using(customer_id=(select auth.uid()) or provider_id=(select auth.uid()) or (select private.is_admin()));
drop policy if exists service_requests_participant_update on public.service_requests;
create policy service_requests_participant_update on public.service_requests for update to authenticated using(customer_id=(select auth.uid()) or provider_id=(select auth.uid()) or (select private.is_admin())) with check(customer_id=(select auth.uid()) or provider_id=(select auth.uid()) or (select private.is_admin()));
drop policy if exists request_messages_participant_select on public.request_messages;
create policy request_messages_participant_select on public.request_messages for select to authenticated using(exists(select 1 from public.service_requests r where r.id=request_id and(r.customer_id=(select auth.uid()) or r.provider_id=(select auth.uid()) or (select private.is_admin()))));
drop policy if exists service_reviews_admin_select on public.service_reviews;
create policy service_reviews_admin_select on public.service_reviews for select to authenticated using((select private.is_admin()));
drop index if exists public.provider_services_provider_created_idx;
