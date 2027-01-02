# MaisuApp 2.0 — Architecture baseline

## Decision
The new web application is isolated under `apps/maisuapp-web`. It uses Next.js 16.5.3 (Active LTS), React 19.3.1, TypeScript 5.9.3, Node.js 24, and the Supabase SSR libraries. Vercel preview functions are configured for Tokyo (`hnd1`).

Next.js 14 was not selected because it is outside the current support policy. The legacy Laravel application remains separate and is not the production target for this rebuild.

## Implemented
- Responsive Portuguese-first discovery landing page for Japanese and foreign residents across Tottori, Shimane, Okayama, Hiroshima, and Yamaguchi.
- Region selector and service-category discovery UI.
- Clear unpublished-catalog state; no unverified business profiles are represented as verified or publicly listed.
- Supabase browser/server SSR client scaffolding using `@supabase/ssr` 0.12.7 and publishable-key-only configuration.
- Next.js 16 `proxy.ts` refresh path using `auth.getClaims()`.
- Security response headers: nosniff, frame denial, strict-origin referrer policy, and restricted browser permissions.
- Exact dependency versions and npm lockfile.

## Validation
- `npm run lint`: passed.
- `npm run typecheck`: passed.
- `npm run build`: passed; static route prerendered.
- Local production server: HTTP 200.
- Security headers verified from local HTTP response.
- No Supabase project is yet provisioned for MaisuApp; no production database was read or modified.

## Data and access design
The gBizINFO data collected previously remains in an isolated SQLite staging file on the MSI. It is not copied into this repository or exposed through the public site. Public catalog reads must be limited to explicitly approved, published business records. Candidate, hidden, disputed, opted-out, or unclaimed records must not be exposed as verified listings.

The next backend step is to provision a dedicated Supabase project in the MaisuApp organization, region `ap-northeast-1` (Tokyo). Do not reuse the unrelated Lotocross or HaidaiPRO projects. After the project exists:
1. Create the catalog schema using a reviewed Supabase migration.
2. Enable RLS on every exposed table.
3. Permit public reads only for `catalog_status = 'published'` and `status = 'active'`.
4. Keep candidate import and publication approval in a server-only process with audit logging.
5. Generate TypeScript database types and connect the app with only the publishable key.
6. Configure Vercel Preview environment variables from the dedicated Supabase project.

## Deployment boundary
The Vercel project `maisuapp-mvp-preview` is used only for a reviewable preview and has its root directory set to `apps/maisuapp-web`, framework Next.js, Node 24, and Tokyo serverless region. Do not promote this preview to production until Supabase RLS, authentication, business-owner claim, data-rights review, and end-to-end tests are complete.
