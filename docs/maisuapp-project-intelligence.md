# MaisuApp — Project Intelligence Baseline

**Review date:** 2026-12-31  
**Purpose:** establish a source-grounded baseline for product, business, AI, and engineering decisions.  
**Status:** preliminary; this is not a claim that every file in the archive has been reviewed.

## 1. Executive direction

MaisuApp should be treated as a Japan-focused service and support platform for foreign residents, with AI used to reduce language, discovery, trust, and coordination friction. The broad vision is promising as a direction, but it is not yet a validated business model.

**Operating principle:** do not add features until a narrowly defined customer problem is observed, a real workflow is completed, and willingness to pay is demonstrated.

Separate two products that have different jobs:

1. **Public MaisuApp assistant:** helps a foreign resident or visitor solve a specific Japan-related task, in their language, and safely connects them to verified services where relevant.
2. **Internal MaisuApp Project Intelligence:** helps the founder and team retrieve project history, compare decisions, understand architecture, track assumptions, and turn evidence into executable work.

Do not expose internal business plans, private documents, developer correspondence, credentials, or personal records to the public assistant.

## 2. What the historical project actually proposed

The 2023 project brief (Doc Site MaisuApp/MaisuApp Project 2023.pdf, 8 pages) defines a two-sided service marketplace:

- Customers describe the service and location.
- The platform filters relevant professionals by factors such as distance and speed.
- Up to three professionals respond and contact the customer with quotations.
- The customer chooses using price and reviews.
- Providers create service listings and wait for matching requests.
- The stated operational target was for a professional to contact the customer within 30 minutes.
- The original monetization concept included provider credit packages to unlock customer contact details.
- The stated technology priorities were mobile-first access, integrated website and app, lightweight performance, and fast page loading.

The English project presentation in MaisuApp Presentation2023 04 03 repeats this marketplace concept. These are historical design intentions, not proof that the workflows were launched or achieved.

## 3. Historical commercial and operating material

The archive contains evidence of substantial prior work:

- Market research folders include GetNinjas, TaskRabbit, Zehitomo, YOLO Japan, gig-economy material, persona research, and population research.
- The 2024 media plan workbook describes a launch campaign for a service marketplace app for foreigners in Japan and includes proposed media and promotion line items. Planned figures must not be represented as actual spend or results without accounting evidence.
- Marketing assets include provider/customer QR codes, campaign creative, freelancer guides, social assets, and course material.
- The legal folder contains older site terms, privacy and personal-information documents, and professional employment-placement licensing material. These documents require a current Japan-specific legal review before reuse.
- The developer archive contains proposals and work records from multiple vendors, including iPatco, FatBit, White Label Fox, and others.

### Vendor lesson

The White Label Fox proposal dated 2023-07-07 described a $5,000 white-label package. It specified manual provider settlement, paid add-ons for customizations, no included product documentation, and restrictions around third-party service changes and support. This is a reason to retain control of source code, data, deployment, documentation, and integrations.

## 4. Current codebase observed on GitHub

Repository: maisuapp/MaisuApp  
Reviewed branch: feat/maisuapp-bot-mvp-hardening  
Vercel project: maisuapp-mvp-preview

The current branch is not a Next.js/Supabase application. The files inspected show:

- Laravel 8.79 / PHP 8.0+ backend.
- Vue 2.5 and Laravel Mix in package.json.
- Blade homepage in resources/views/homepage.blade.php.
- Vercel PHP runtime configured in vercel.json.
- Existing models and endpoints for service requests, provider signups, providers, and orders.

Do not assume that a Supabase or Next.js architecture is currently deployed. Any future migration must be based on a deliberate architecture decision and verified data migration plan.

## 5. AI and intelligence components already present in source

The reviewed branch contains several useful building blocks:

- BotService: calls Gemini when GEMINI_API_KEY is configured; otherwise returns a transparent fallback. It maintains short conversation history in cache.
- KeigoToneAdapter: adapts messages for Japanese business etiquette, with contexts for initial contact, negotiation, and disputes.
- ProviderIntelligenceService: standardizes all 47 Japanese prefectures, normalizes Japanese phone numbers, deduplicates provider identities, and supports quality/reputation data.
- ServiceProvider: stores profile summaries, skills vectors, cultural tags, reputation and audit fields.
- PublicMarketplaceController: lists verified providers, receives service requests and provider signups, and provides a phrasebook translation endpoint.
- ProfessionalWebhookController: accepts signed provider-ingestion webhooks and dispatches processing jobs.
- Provider profile claiming and verification flows exist, including a distinction between email/social verification and identity verification.

These are useful foundations, but the presence of classes and routes does not prove that the public webapp is using them successfully.

## 6. Blocking gaps found in the deployed web experience

Read-only checks were performed against the public domain and the current source branch.

### 6.1 Public API is not responding

The public homepage https://maisuapp.com returned HTTP 200. The following public API paths returned HTTP 404 during the check:

- /api/health
- /api/professionals
- /api/service-requests
- /api/bot/message

The source contains Laravel API routes, and the initial vercel.json excluded /api/* from its catch-all rewrite. An isolated preview branch added explicit rewrites for the public MVP endpoints to /api/index.php, but those endpoints still returned HTTP 404 after deployment. Build logs showed a static-only output and no PHP function build step. Therefore, the root cause is not confirmed and a rewrite-only change is insufficient. The Vercel project root/output settings and PHP function inclusion must be diagnosed before the backend can be considered live.

### 6.2 The browser is deliberately falling back to local-only preview behavior

public/webapp/app.js defines localPreviewFallback. When an API request returns 404 or a network TypeError, the browser simulates selected operations and stores test requests and provider signups in localStorage.

The interface explicitly labels this state as a web preview and tells users that their data is not sent to the team or providers. This is transparent demo behavior, but it is not a production marketplace transaction.

### 6.3 The advertised AI search button is not wired

The homepage calls executeAiSearch() from its search input and button. The reviewed app.js contains no implementation of that function, and the homepage has no inline script defining it. The primary “Buscar com IA” action is therefore not connected in the inspected source.

### 6.4 The public frontend does not call the existing bot endpoint

The reviewed app.js calls provider, request, signup, health, and phrasebook endpoints. It does not call /api/bot/message. The Gemini-backed bot exists in backend code but is not connected to the public UI in this branch.

### 6.5 Vercel configuration needs attention

At the time of inspection:

- The latest deployment on the feature branch was READY, but was a preview deployment, not the production target.
- The production deployment record was associated with an earlier commit.
- An isolated preview deployment of the API-rewrite experiment also reached READY, but the API paths remained 404. Its build logs showed static output only and no PHP function build step. The experiment was closed without merging.
- The public homepage's title/content aligns with public/webapp/index.html, while the Laravel Blade homepage has a different title and separate UI. Confirm which artifact Vercel is actually serving and which output directory is configured.
- maisuapp.com was attached to the Vercel project and marked verified.
- www.maisuapp.com was not listed among the project's attached domains.
- The Vercel project environment-variable listing returned no variables. The code expects configuration such as APP_KEY, database settings, GEMINI_API_KEY, and optionally GOOGLE_TRANSLATE_KEY. Verify actual runtime configuration before assuming these dependencies are active.

A successful homepage response is not evidence that the backend, database, AI, or marketplace workflow is operational.

## 7. Product hypotheses — not yet validated

The next product should not attempt to solve every problem faced by every foreigner in Japan at once.

Recommended hypothesis to test first:

**A multilingual concierge for foreign residents in one local market, beginning with Izumo/Shimane, that turns a confusing need into a clear Japanese request and helps the person reach a verified provider or relevant support organization.**

Potential high-friction journeys to research include:

- Finding and contacting a trustworthy local service provider.
- Preparing a clear Japanese message or request.
- Understanding what information a provider or institution needs.
- Comparing offers, scope, timing, and price without language confusion.
- Knowing whether a provider is verified and what that verification actually means.

Tourists and residents should be treated as separate segments until evidence shows a shared high-value workflow. Tourists have shorter, more episodic needs; residents have potentially recurring needs and local relationships.

AI should perform bounded tasks: intake, clarification, classification, translation, drafting, matching suggestions, and follow-up reminders. It should not invent availability, prices, credentials, legal conclusions, medical advice, or guarantees. Human review should remain for identity verification, disputes, regulated services, payments, and high-impact decisions.

## 8. Recommended staged execution

### Stage A — Make the current product truthful and technically real

1. Fix Vercel routing for Laravel API paths.
2. Verify the database connection and required environment configuration without exposing secrets.
3. Connect the homepage to real API responses and remove any silent local-only fallback from production behavior.
4. Implement the missing AI-search action or remove the AI claim until it works.
5. Connect the user-facing assistant to the backend bot endpoint with rate limits, abuse controls, privacy notices, and clear fallback behavior.
6. Verify provider onboarding, manual verification, request persistence, and admin triage end to end.
7. Attach and verify the canonical domain configuration, including the intended www behavior.

### Stage B — Prove a narrow business loop

1. Choose one customer segment, one city/area, and two or three service categories.
2. Interview customers and providers before adding new modules.
3. Manually fulfil a small number of real requests.
4. Record time-to-first-response, match rate, quote rate, completion rate, repeat use, complaints, and willingness to pay.
5. Charge only after the user receives clear value; test provider-paid qualified leads or a transparent success fee rather than assuming that prepaid credits will work.

### Stage C — Add defensible intelligence

1. Build a curated, versioned knowledge base from approved project documents and verified Japan-related sources.
2. Add retrieval with citations, language-aware search, and clear freshness metadata.
3. Keep internal founder/project knowledge separate from public customer knowledge.
4. Add provider matching only after the provider data is accurate, claimed, verified, and sufficiently dense in the target area.
5. Automate repeatable low-risk work; preserve human approval for sensitive or regulated workflows.

## 9. Governance and data protection

The archive includes business documents as well as files that may contain personal identity, banking, tax, or contact information. Those sensitive files must not be bulk-ingested into a general AI knowledge base.

Knowledge ingestion should be allowlisted by folder and file type, with:
- Exclusion of credentials, identity documents, bank records, tax records, private contact lists, and unrelated family/personnel records.
- Access separation between internal project intelligence and public user-facing AI.
- Source, date, owner, and confidence metadata.
- A process to mark outdated decisions as superseded without deleting historical context.
- Explicit user consent and retention rules for personal data submitted through the product.

## 10. Decision register

| Item | Current status | Next evidence required |
|---|---|---|
| Two-sided services marketplace | Historical concept documented | Real requests and completed matches |
| Credit-based lead monetization | Historical proposal | Provider willingness to pay for qualified leads |
| AI assistant | Backend service exists; UI integration not demonstrated | Live API test with configured model |
| AI search | UI call exists; function missing in inspected source | Working end-to-end search |
| Provider trust layer | Models and verification code exist | Real verified provider records and review process |
| Database-backed requests | Backend code exists; public API returned 404 | Successful production write/read test |
| Public webapp | Homepage responds HTTP 200 | Full customer journey test |
| Japan-wide launch | Not validated | Local-market proof before expansion |

## 11. Non-negotiable project rules

- No fake listings, invented prices, or false verification badges.
- No claim that an order was sent unless the backend confirms it.
- No public use of private project files.
- No production deployment directly from an unreviewed feature branch.
- Every feature must have an owner, success metric, test, and rollback path.
- Product progress is measured by completed customer outcomes and revenue, not by number of features or lines of code.
