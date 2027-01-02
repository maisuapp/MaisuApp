# gBizINFO integration — setup and operating procedure

## Current state

- gBizINFO is a source for incorporated/registered entities and corporate activity records, not a complete list of local service providers.
- The National Tax Agency states that individual business operators (個人事業者) are not assigned a 法人番号. Many sole proprietors and freelancers therefore will not appear in this source. Source: https://www.houjin-bangou.nta.go.jp/shitsumon/shosai.html?selQaId=00130
- The private table `public.business_directory_candidates` is used for source records and human review.
- The public marketplace tables remain separate. gBizINFO candidates are never public automatically.
- Initial Chugoku pilot imported 96 active candidate records: Tottori 18, Shimane 19, Okayama 20, Hiroshima 20, Yamaguchi 19.
- Supabase Edge Function: `gbizinfo-sync` (JWT verification enabled).
- Admin Center section: `Empresas gBizINFO`.

## One-time secret configuration
The API token must never be committed to Git or pasted into a chat.

1. Open Supabase Dashboard for project `ixkiyuaeijmitwlubcdh`.
2. Open **Project Settings → Edge Functions → Secrets**.
3. Add secret:
   - Name: `GBIZINFO_API_TOKEN`
   - Value: the private API token issued by gBizINFO for this account.
4. Save the secret. Do not put it in any `.env.example`, migration, database row, browser storage, or source file.

## Run a manual sync
1. Sign in to the MaisuApp Preview with an administrator account.
2. Open `/admin`.
3. Select **Empresas gBizINFO**.
4. Click **Sincronizar 5 províncias**.

The Admin Center page selector supports pages 1–10, up to 100 records per prefecture per run for codes 31–35. After a successful run, the UI advances to the next page and wraps to page 1 after page 10. The API query filters commercial legal-entity types and records with activity data. Corporate status is retained as returned by the source; it is not interpreted as proof of service activity.

The function uses Supabase service-role access only inside the Edge Function. It checks the caller's authenticated user and requires `app_metadata.role=admin`.

## Pagination and expansion
The gBizINFO search API supports pages 1–10 and up to 5,000 records per page. Do not request the maximum by default. Start with limit 100, validate results and request additional pages deliberately. A scheduled incremental sync is not active yet. Add it only after the token is configured, the first cloud sync succeeds and request frequency is confirmed against the current gBizINFO terms.

## Review and publication
Candidate statuses:
- `pending`: not yet reviewed.
- `relevant`: human reviewer confirmed this business is a plausible fit for a MaisuApp category; this does not publish it.
- `needs_enrichment`: further independent research is required.
- `not_relevant`: not suitable for the service directory.

A future public listing must require separate checks for current activity, service relevance, category, publication rights, and business claim/verification. Do not copy personal contacts or assume that a corporate record proves a consumer service exists.

## Source documentation
- API guide: https://content.info.gbiz.go.jp/api/index.html
- API Swagger: https://api.info.gbiz.go.jp/hojin/swagger-ui/index.html
- API/data download terms: https://help.info.gbiz.go.jp/hc/ja/articles/4999421139102-API-%E3%83%87%E3%83%BC%E3%82%BF%E3%83%80%E3%82%A6%E3%83%B3%E3%83%AD%E3%83%BC%E3%83%89%E5%88%A9%E7%94%A8%E8%A6%8F%E7%B4%84
