# MaisuApp 2.0 — Web
Next.js 16 App Router, React 19, TypeScript, and Supabase SSR.

## Local development
1. Node.js 22+ (Node 24 recommended).
2. Copy `.env.example` to `.env.local` after the dedicated MaisuApp Supabase project is provisioned.
3. Run `npm ci`, then `npm run dev`.
4. Open http://localhost:3000.

This application is isolated from the legacy Laravel app. It starts as a catalog/discovery experience and never invents providers or publishes unverified gBizINFO candidates.

## Security
- Only publishable Supabase keys may use the `NEXT_PUBLIC_` prefix.
- Never expose service-role or secret keys to the browser.
- Public catalog records must be limited to approved/published records and protected by explicit RLS policies.
