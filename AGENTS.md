# MaisuApp — project operating rules

## Product and architecture
- This repository is the Laravel 8.79 / PHP 8 application. Verify the current code before assuming another stack or architecture.
- Treat the GitHub repository and the current branch as the source of truth. Do not assume files in other MaisuApp folders are part of this repository.
- Product audience: all Japanese and foreign residents/customers/providers. Initial territory: the five Chugoku prefectures (Tottori 31, Shimane 32, Okayama 33, Hiroshima 34, Yamaguchi 35).
- Initial product model: Model A, a discovery catalog and lead-generation service. Import only commercial business data from sources whose terms permit commercial reuse and public display. Keep unclaimed records clearly labelled and unpublished until source rights and service relevance are reviewed.
- Do not invent providers, credentials, prices, availability, reviews, or successful request submissions. Never equate an email claim with identity verification.
- Clearly distinguish simulated preview behavior from persisted backend behavior.

## Safety boundaries
- This repository currently contains pre-existing uncommitted changes. Preserve them exactly. Do not reset, clean, stash, stage, amend, or overwrite unrelated files.
- Never read, print, copy, or transmit .env, db_maisu_backup.sql, credentials, tokens, private keys, or production data. Use .env.example only to understand variable names.
- Do not connect preview/staging to the production database. Do not run migrations or seeders until an isolated staging database is explicitly provisioned and the user approves the operation.
- Do not deploy, change Vercel project settings, DNS, domains, production environment variables, payment providers, or live integrations without explicit authorization.
- Use synthetic test users and records. Never use real customer/provider personal data in prompts or test fixtures.

## Engineering
- Inspect git status before every task and report existing changes separately from new changes.
- Prefer a dedicated feature branch or Git worktree. Do not work directly on a production branch.
- Before modifying architecture, explain the plan, affected files, compatibility risks, rollback path, and tests.
- Validate Laravel routes, middleware, controllers, services, frontend/backend contracts, authentication, authorization, input validation, and error handling.
- For PHP deployment work, verify the runtime and document root rather than assuming a successful build means PHP executes. Evaluate Docker/FrankenPHP only with a separate staging target.
- Never mark an endpoint healthy based only on compilation or static page rendering.

## Validation and reporting
- Inspect available Composer scripts and PHPUnit configuration before selecting test commands.
- Run safe, non-destructive tests and builds. Do not run database-dependent tests against unknown or production connections.
- Report HTTP status, response shape, relevant logs, test commands, and whether a result was verified locally or remotely.
- Keep changes reviewable; do not commit or push unless explicitly asked.
