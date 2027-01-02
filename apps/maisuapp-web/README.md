# MaisuApp 3.0 — Web

Next.js 16 App Router, React 19, TypeScript, and Supabase SSR. The existing customer, professional, and admin journeys remain available.

## OneTap — Document-to-Action

- Route: /one-tap; accepts JPG, PNG and WebP photos/screenshots (source file up to 6 MB).
- Browser resizes the image before sending it; the API accepts only a compact JPEG payload.
- Requires a signed-in MaisuApp user. The endpoint applies a best-effort per-user in-memory rate limit (3 requests per 5 minutes per runtime instance).
- Provider selection: OpenAI, Gemini, or an explicit side-by-side benchmark. Benchmark runs both providers against the same image and schema.
- AI credentials are server-only: OPENAI_API_KEY and GEMINI_API_KEY. Optional model overrides: OPENAI_MODEL, GEMINI_MODEL.
- Images and analysis results are not written to the database. OpenAI requests set store: false; the app does not retain the uploaded image after the request.
- The prototype is an explanatory aid, not a source of official or professional advice. High-impact topics are flagged for human/official confirmation.

## Local development

1. Node.js 24.x.
2. Copy .env.example to .env.local and configure the dedicated MaisuApp Supabase project.
3. Add AI provider keys only to server environment variables; never expose them with NEXT_PUBLIC_.
4. Run npm ci, then npm run dev.
5. Open http://localhost:3000.

## Security and deployment

- Only publishable Supabase keys may use the NEXT_PUBLIC_ prefix. Never expose service-role or AI provider keys to the browser.
- Preview must use isolated test data; do not apply migrations or seeders to an unknown or production database.
- The OneTap endpoint requires Supabase authentication and returns Cache-Control: no-store.
- The in-memory rate limit is only a prototype safeguard; before public launch, replace it with a shared durable limiter (for example, a dedicated Redis/KV or database RPC) and configure account quotas/abuse monitoring.
- Configure AI keys in Vercel Preview environment only after confirming the intended project/environment scope.

Cost estimates are displayed only when the four per-million-token rates are configured from current official provider pricing: OPENAI_INPUT_USD_PER_1M, OPENAI_OUTPUT_USD_PER_1M, GEMINI_INPUT_USD_PER_1M and GEMINI_OUTPUT_USD_PER_1M. No model price is hardcoded.

## OneTap guest trial
- OneTap silently starts a Supabase anonymous session so a visitor can analyze before registering.
- A visitor receives one free analysis per anonymous session (best-effort in-memory 24-hour quota); signed-in users retain the existing three-request/5-minute prototype quota.
- After a result, a guest can open the existing customer sign-up flow. Email confirmation returns to /one-tap when that signup originated there.
- Enable Authentication > Sign In / Providers > Allow anonymous sign-ins in the Supabase project before testing. Supabase anonymous users are temporary and can be lost when browser storage is cleared; Supabase recommends CAPTCHA/Turnstile and cleanup of old anonymous users.
- Preview and Production currently share the same Supabase project. Enabling anonymous sign-ins changes that shared Auth configuration; do not enable it on the shared project for public traffic until a dedicated staging Auth/database or explicit production approval is in place.
- The in-memory quota is not a production abuse-control mechanism. Before public launch, add CAPTCHA/Turnstile and a durable shared rate limiter/cost budget.
