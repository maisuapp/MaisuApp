# MaisuApp — Vercel Deployment Diagnosis

**Date:** 2026-12-31  
**Scope:** isolated Vercel projects only. No changes to the maisuapp.com project or its production domains.

## Confirmed causes and observations

### 1. The previous preview was static-only
The first routing experiment deployed to the existing maisuapp-mvp-preview project. Its build finished in 37 ms with a static output and did not build a PHP function. Explicit URL rewrites alone did not make Laravel APIs available. This project's build/root/output configuration must not be assumed to be the Laravel repository root.

### 2. The PHP community runtime is archived
The current repository config uses vercel-php@0.9.0. The upstream vercel-community/php repository was archived on 2026-10-29. Its README says it is a community runtime, not officially supported by Vercel, and recommends Docker/container deployment for new projects.

Sources:
- https://github.com/vercel-community/php
- https://vercel.com/docs/functions/configuring-functions/runtime
- https://changelog.vercel.com/kb/guide/deploy-php-on-vercel-with-docker

### 3. A clean project-root PHP build was created
Created isolated Vercel project maisuapp-php-backend-preview with repository root, no custom domain, region hnd1, and a generated application key scoped only to that project. The build successfully installed Composer dependencies (89 packages) and reached READY.

Deployment:
- Project ID: prj_yq7rbz2ATsFeOEACd8QDnGn5yIxo
- Deployment ID: dpl_3dHwDth2Zs14Hc4YVhQM4ut2crHh
- URL: https://maisuapp-php-backend-preview.vercel.app
- Source: branch fix/api-routing-preview-v1, commit e0a22789f77e5fdc8d1e101568a6c99289956836

### 4. Runtime verification failed
The deployment returned FUNCTION_INVOCATION_FAILED (HTTP 500) on:
- /api/health
- /api/professionals
- /api/bot/message

Vercel runtime logs reported Application exited with code 1. The root-level / request returned the raw contents of public/index.php with application/x-httpd-php, proving that the request routing/runtime arrangement is not correctly serving the Laravel app.

### 5. Environment mismatch was corrected for the isolated project
The first deployment was targeted as a production deployment of the new isolated Vercel project, while the application key was initially scoped only to Preview. The isolated project received a separate app key and basic Laravel settings in its own Production environment for this project's deployment. No variables were written to the existing production project.

### 6. Database is not configured
The new project has no database environment variables. The health endpoint reports database connectivity, and marketplace routes require a real persistent database. Do not connect the preview to the production database. No provider records or customer data were copied.

## Recommended deployment direction

Stop investing in the archived vercel-php@0.9.0 runtime.

Use Vercel's current PHP container approach (Dockerfile + FrankenPHP/Caddy, or a compatible HTTP-serving container) after:
1. Selecting the Container framework preset on a dedicated preview project.
2. Removing the old functions custom PHP runtime declaration from the preview deployment configuration.
3. Including the Dockerfile and its runtime configuration in the deployment bundle; the current .vercelignore excludes Dockerfile and docker/.
4. Ensuring the web server listens on the Vercel-provided PORT (or port 80).
5. Removing database migrations from container startup. Run migrations as a controlled deployment step, not every instance startup.
6. Provisioning an isolated, persistent staging database and setting only staging credentials on the preview project.
7. Adding a minimal smoke test for /, /api/health, /api/professionals, request submission, and bot endpoint.
8. Confirming no production custom domain or production database is attached to the preview.

Vercel's PHP Docker guide explicitly notes that container-local files are ephemeral and relational data should live in a managed external database.

## Current release status

**Not approved for public beta.** Build success is not equivalent to a working backend. The PHP function runtime and persistent database remain blockers. Production was not changed.
