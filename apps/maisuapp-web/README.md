# MaisuApp 3.0 — Web

Next.js 16 App Router, React 19, TypeScript, and Supabase SSR. The existing customer, professional, and admin journeys remain available.

## OneTap — Hybrid local-first document reading

- Route: /one-tap; accepts JPG, PNG and WebP photos/screenshots (source file up to 6 MB).
- Images are resized in the browser and OCR is performed locally with Tesseract.js (Japanese + English language data). The image itself is not uploaded to the MaisuApp API or an AI provider for local OCR.
- Local mode detects text, date-like strings and yen amounts and presents a cautious checklist. OCR may misread Japanese characters, dates and amounts; users must verify against the original.
- Tesseract.js and its language data are fetched from public CDNs on first use. This has no per-request AI fee, but requires internet access and downloads worker/language assets to the browser.
- Optional cloud fallback is implemented as a text-only server route. It accepts OCR text only (not the original image), requires a separate explicit user consent, and remains fail-closed unless both ONETAP_GEMINI_FREE_TIER_CONFIRMED=true and ONETAP_GOOGLE_TERMS_APPROVED=true are set. It also requires GEMINI_API_KEY.
- Do not set the cloud approval flags until the provider's current terms, data handling, user age eligibility, project billing state and free-tier eligibility have been verified. Never enable paid billing or add a payment method without the owner's explicit approval.
- Local OCR does not require login or Supabase and does not save the image or OCR output to the MaisuApp database.
- High-impact content (medical, immigration, legal, tax, debt/financial, employment) is flagged for official/professional confirmation. This is an explanatory aid, not a substitute for professional advice.

## Local development

1. Node.js 24.x.
2. Copy .env.example to .env.local and configure the dedicated MaisuApp Supabase project.
3. Add AI provider keys only to server environment variables; never expose them with NEXT_PUBLIC_.
4. Run npm ci, then npm run dev.
5. Open http://localhost:3000.

## Security and deployment

- Only publishable Supabase keys may use the NEXT_PUBLIC_ prefix. Never expose service-role or AI provider keys to the browser.
- Preview must use isolated test data; do not apply migrations or seeders to an unknown or production database.
- The OneTap endpoint supports guest sessions through a short-lived HttpOnly cookie or signed-in accounts; responses use Cache-Control: no-store.
- The in-memory rate limit is only a prototype safeguard; before public launch, replace it with a shared durable limiter (for example, a dedicated Redis/KV or database RPC) and configure account quotas/abuse monitoring.
- Configure AI keys in Vercel Preview environment only after confirming the intended project/environment scope.

Cost estimates are displayed only when the four per-million-token rates are configured from current official provider pricing: OPENAI_INPUT_USD_PER_1M, OPENAI_OUTPUT_USD_PER_1M, GEMINI_INPUT_USD_PER_1M and GEMINI_OUTPUT_USD_PER_1M. No model price is hardcoded.

## OneTap guest trial (zero-extra-infrastructure mode)
- Visitors can open OneTap without creating an account or a Supabase anonymous user. The API uses a short-lived HttpOnly guest cookie and a best-effort in-memory session quota; this is suitable for private preview validation, not production abuse prevention.
- No Supabase Auth setting or database/RLS policy is changed for guest access.
- The AI endpoint is fail-closed: it makes no provider request unless ONETAP_GEMINI_FREE_TIER_CONFIRMED=true is explicitly configured in the Preview environment after verifying the Gemini API project has billing disabled and free-tier access. Do not set this flag on a billable project.
- OneTap now calls Gemini only. Automatic OpenAI x Gemini benchmarking is disabled to prevent two billable requests per document.
- If the free-tier project cannot serve the selected model, keep the gate closed. Never add a payment method or enable Cloud Billing without the owner's explicit approval.
- Guest cookies and in-memory quotas are not a durable distributed rate limiter; add Turnstile and durable abuse/cost controls before public launch.
