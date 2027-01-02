-- Follow-up hardening: private review metadata and reliable customer request authorization.
drop policy if exists service_reviews_public_read on public.service_reviews;
drop policy if exists service_reviews_admin_select on public.service_reviews;
create policy service_reviews_admin_select on public.service_reviews for select to authenticated using((select auth.jwt()->'app_metadata'->>'role')='admin');
create index if not exists service_requests_service_idx on public.service_requests(service_id);
create index if not exists request_messages_sender_idx on public.request_messages(sender_id);
create index if not exists service_reviews_customer_idx on public.service_reviews(customer_id);
create index if not exists service_reviews_provider_idx on public.service_reviews(provider_id);
create index if not exists admin_audit_logs_actor_idx on public.admin_audit_logs(actor_user_id);
drop policy if exists service_requests_customer_insert on public.service_requests;
create policy service_requests_customer_insert on public.service_requests for insert to authenticated
with check((select auth.uid())=customer_id and status='new' and exists(
 select 1 from public.provider_services s join public.public_provider_profiles p on p.user_id=s.provider_id
 where s.id=service_requests.service_id and s.provider_id=service_requests.provider_id and s.status='approved' and s.is_active=true
));
