# MaisuApp 3.0 — OneTap architecture

## Product decision
Everyday Japan, multilingual UX (Japanese, Brazilian Portuguese, English, Spanish), and provider benchmarking. The first use case is photo/screenshot → document explanation → dates, amounts, required items and next steps.

## Request flow
1. User signs in through the existing Supabase Auth flow.
2. Browser accepts JPG/PNG/WebP up to 6 MB, downsizes to JPEG (max 2,200 px long edge and compact request payload), and posts it to /api/one-tap/analyze.
3. Route validates MIME, payload size, language and provider; checks the Supabase user; applies a prototype in-memory quota (3 requests / 5 minutes / user / function instance).
4. OpenAI Responses API or Gemini generateContent receives the same image and output contract. benchmark runs both concurrently only when explicitly selected.
5. Results are returned with model, latency and token usage for human comparison. No image, prompt transcript or result is persisted by the app.

## Output contract
Document title/type, plain-language summary, key dates with urgency, amounts, possible required items, prioritized action steps, confirmation questions, risk level and caution. The model is instructed to extract only visible facts, never invent official URLs or claim to have completed an action.

## Safety and privacy
- Server-only provider credentials. Never put AI keys in client bundles.
- OpenAI Responses requests use store: false; endpoint responses use Cache-Control: no-store.
- The app does not upload to Supabase Storage or write analysis to database tables.
- Medical, immigration, legal, tax, debt/finance and other high-impact documents are flagged high-risk and must be confirmed with the responsible authority or qualified professional.
- Prompt-injection text inside the document is treated as untrusted content.
- The current per-instance rate limiter is not production-grade; before launch, use shared durable rate limiting, cost budgets, abuse detection and retention/deletion controls.
- Initial prototype accepts images only; PDFs and multi-page documents are intentionally deferred.

## Benchmark protocol
Use the same test image, language and output schema across providers. Compare field accuracy (dates, amounts, entities), omission/hallucination rate, action usefulness, language quality, latency and actual provider-reported usage. Price comparison must use the current official price sheet for the exact model and token classes; do not infer cost from latency or tokens alone. Preserve a consented synthetic/de-identified test set, never real personal documents.

## Rollout
Feature branch and Vercel Preview only. No production merge, migrations, schema changes, payments or persistent document storage in this phase. Configure OPENAI_API_KEY and GEMINI_API_KEY in Preview environment after verifying project scope.


## Cost benchmark configuration
Set current official per-million-token prices for each selected model using OPENAI_INPUT_USD_PER_1M, OPENAI_OUTPUT_USD_PER_1M, GEMINI_INPUT_USD_PER_1M and GEMINI_OUTPUT_USD_PER_1M. The API returns an estimated USD cost only when both rates and token counts are available. Rates are intentionally not hardcoded because model pricing changes; refresh them from each provider's official pricing page before interpreting cost comparisons.
