import { createClient } from "npm:@supabase/supabase-js@2";

const ALLOWED_ORIGINS = new Set([
  "https://maisuapp-mvp-preview-1l354k8gu-maisu-app.vercel.app",
  "https://maisuapp-mvp-preview-42s8hxobp-maisu-app.vercel.app",
  "https://maisuapp-mvp-preview-fg45xv27l-maisu-app.vercel.app",
  "https://maisuapp-mvp-preview-git-feat-maisuapp-bot-mvp-7f4544-maisu-app.vercel.app",
  "https://maisuapp.com",
  "https://www.maisuapp.com",
  "http://localhost:3000",
]);
const PREFECTURES: Record<string, string> = {
  "31": "鳥取県",
  "32": "島根県",
  "33": "岡山県",
  "34": "広島県",
  "35": "山口県",
};
const CORPORATE_TYPES = "301,302,303,304,305,399,401,499";
const MAX_LIMIT = 100;
const REQUEST_TIMEOUT_MS = 20000;
const STALE_RUN_MS = 3 * 60 * 1000;
const COOLDOWN_MS = 60 * 1000;

Deno.serve(async (req: Request) => {
  if (req.method === "OPTIONS") {
    return new Response(null, { status: 204, headers: corsHeaders(req) });
  }
  if (req.method !== "POST") return json(req, { error: "Method not allowed." }, 405);

  const supabaseUrl = Deno.env.get("SUPABASE_URL");
  const anonKey = Deno.env.get("SUPABASE_ANON_KEY");
  const serviceRoleKey = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");
  const gbizToken = Deno.env.get("GBIZINFO_API_TOKEN");
  if (!supabaseUrl || !anonKey || !serviceRoleKey) return json(req, { error: "Supabase function environment is incomplete." }, 500);
  if (!gbizToken) return json(req, { error: "GBIZINFO_API_TOKEN is not configured in Supabase Edge Function secrets." }, 503);

  const authorization = req.headers.get("Authorization");
  if (!authorization?.startsWith("Bearer ")) return json(req, { error: "Authentication required." }, 401);

  const userClient = createClient(supabaseUrl, anonKey, {
    global: { headers: { Authorization: authorization } },
    auth: { persistSession: false, autoRefreshToken: false },
  });
  const { data: authData, error: authError } = await userClient.auth.getUser();
  const user = authData.user;
  if (authError || !user || user.app_metadata?.role !== "admin") {
    return json(req, { error: "Administrator access required." }, 403);
  }

  let body: unknown;
  try {
    body = await req.json();
  } catch {
    return json(req, { error: "Request body must be valid JSON." }, 400);
  }
  if (!body || typeof body !== "object" || Array.isArray(body)) {
    return json(req, { error: "Request body must be a JSON object." }, 400);
  }

  const input = body as { prefectures?: unknown; page?: unknown; limit?: unknown };
  let prefectures: string[];
  if (input.prefectures === undefined) {
    prefectures = Object.keys(PREFECTURES);
  } else {
    if (!Array.isArray(input.prefectures) || input.prefectures.length < 1 || input.prefectures.length > 5) {
      return json(req, { error: "prefectures must be an array containing 1–5 unique codes from 31–35." }, 400);
    }
    if (!input.prefectures.every((code) => typeof code === "string" && Object.hasOwn(PREFECTURES, code))) {
      return json(req, { error: "Only Chugoku prefecture codes 31–35 are supported." }, 400);
    }
    prefectures = [...new Set(input.prefectures as string[])];
    if (prefectures.length !== input.prefectures.length) {
      return json(req, { error: "Duplicate prefecture codes are not allowed." }, 400);
    }
  }

  const page = input.page === undefined ? 1 : Number(input.page);
  const limit = input.limit === undefined ? MAX_LIMIT : Number(input.limit);
  if (!Number.isInteger(page) || page < 1 || page > 10) {
    return json(req, { error: "page must be an integer from 1 to 10." }, 400);
  }
  if (!Number.isInteger(limit) || limit < 1 || limit > MAX_LIMIT) {
    return json(req, { error: `limit must be an integer from 1 to ${MAX_LIMIT}.` }, 400);
  }

  const admin = createClient(supabaseUrl, serviceRoleKey, {
    auth: { persistSession: false, autoRefreshToken: false },
  });
  const now = new Date();
  const staleBefore = new Date(now.getTime() - STALE_RUN_MS).toISOString();

  await admin.from("gbizinfo_sync_runs")
    .update({ status: "timed_out", completed_at: now.toISOString(), error_summary: "Stale running record closed before a new sync." })
    .eq("status", "running")
    .lt("started_at", staleBefore);

  const { data: latestRun } = await admin.from("gbizinfo_sync_runs")
    .select("started_at")
    .order("started_at", { ascending: false })
    .limit(1)
    .maybeSingle();
  if (latestRun?.started_at && now.getTime() - Date.parse(latestRun.started_at) < COOLDOWN_MS) {
    return json(req, { error: "A gBizINFO sync was started recently. Wait at least 60 seconds before trying again." }, 429);
  }

  const { data: run, error: runError } = await admin.from("gbizinfo_sync_runs")
    .insert({ requested_by: user.id, prefectures, page_number: page, page_size: limit, status: "running" })
    .select("id")
    .single();
  if (runError || !run) {
    const status = runError?.code === "23505" ? 409 : 500;
    return json(req, { error: status === 409 ? "Another gBizINFO sync is already running." : "Could not start the sync run." }, status);
  }

  const results: Array<{ prefecture: string; fetched: number; imported: number; skipped: number }> = [];
  let totalFetched = 0;
  let totalImported = 0;

  const finishRun = async (status: "completed" | "partial_failure" | "failed", errorSummary: string | null = null) => {
    const { error } = await admin.from("gbizinfo_sync_runs").update({
      status,
      results,
      error_summary: errorSummary,
      completed_at: new Date().toISOString(),
    }).eq("id", run.id);
    return error;
  };

  const writeAudit = async (action: string, details: Record<string, unknown>) => {
    const { error } = await admin.from("admin_audit_logs").insert({
      actor_user_id: user.id,
      action,
      entity_type: "business_directory_candidate_batch",
      entity_id: null,
      details,
    });
    return error;
  };

  try {
    for (const prefecture of prefectures) {
      const url = new URL("https://api.info.gbiz.go.jp/hojin/v2/hojin");
      url.searchParams.set("prefecture", prefecture);
      url.searchParams.set("corporate_type", CORPORATE_TYPES);
      url.searchParams.set("exist_flg", "true");
      url.searchParams.set("page", String(page));
      url.searchParams.set("limit", String(limit));

      let response: Response;
      try {
        response = await fetch(url, {
          headers: { "X-hojinInfo-api-token": gbizToken, Accept: "application/json" },
          signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS),
        });
      } catch {
        throw new Error(`gBizINFO network request failed for prefecture ${prefecture}.`);
      }
      if (!response.ok) throw new Error(`gBizINFO returned HTTP ${response.status} for prefecture ${prefecture}.`);

      let payload: Record<string, unknown>;
      try {
        payload = await response.json();
      } catch {
        throw new Error(`gBizINFO returned invalid JSON for prefecture ${prefecture}.`);
      }
      const records = Array.isArray(payload?.["hojin-infos"]) ? payload["hojin-infos"] as Record<string, unknown>[] : [];
      totalFetched += records.length;

      const byCorporateNumber = new Map<string, Record<string, unknown>>();
      for (const record of records) {
        const corporateNumber = String(record.corporate_number ?? "").replace(/\D/g, "");
        const companyName = String(record.name ?? "").trim();
        const address = String(record.location ?? "").trim();
        const activityCount = Math.max(0, Math.floor(Number(record.number_of_activity ?? 0)));
        if (!/^\d{13}$/.test(corporateNumber) || !companyName || !address ||
            !address.includes(PREFECTURES[prefecture]) || activityCount < 1) continue;
        byCorporateNumber.set(corporateNumber, record);
      }

      const syncedAt = new Date().toISOString();
      const candidates = [...byCorporateNumber.entries()].map(([corporateNumber, record]) => {
        const sourceUpdated = record.update_date ? new Date(String(record.update_date)) : null;
        const sourceUpdatedAt = sourceUpdated && Number.isFinite(sourceUpdated.getTime()) ? sourceUpdated.toISOString() : null;
        const corporateType = record.kind ?? record.corporate_type ?? null;
        return {
          corporate_number: corporateNumber,
          company_name: String(record.name).trim(),
          company_name_en: record.name_en ? String(record.name_en).trim() : null,
          postal_code: record.postal_code ? String(record.postal_code).trim() : null,
          prefecture_code: prefecture,
          address: String(record.location).trim(),
          corporate_status: record.status === undefined || record.status === null ? null : String(record.status),
          corporate_type: corporateType === null ? null : String(corporateType),
          activity_count: Math.max(0, Math.floor(Number(record.number_of_activity ?? 0))),
          source_name: "gBizINFO",
          source_updated_at: sourceUpdatedAt,
          last_synced_at: syncedAt,
          updated_at: syncedAt,
          source_metadata: {
            source: "gBizINFO / METI",
            api_version: "v2",
            import_scope: "corporate_basic_data_only",
            corporate_type_filter: CORPORATE_TYPES,
            exist_flg: true,
            prefecture_code: prefecture,
            activity_data_present: true,
            corporate_status_as_reported: record.status ?? null,
            manual_review_required: true,
            publication: "not_public_until_independent_review",
          },
        };
      });

      if (candidates.length) {
        const { error } = await admin.from("business_directory_candidates")
          .upsert(candidates, { onConflict: "corporate_number" });
        if (error) throw new Error(`Database upsert failed for prefecture ${prefecture}.`);
      }

      results.push({
        prefecture,
        fetched: records.length,
        imported: candidates.length,
        skipped: records.length - candidates.length,
      });
      totalImported += candidates.length;
      const { error: progressError } = await admin.from("gbizinfo_sync_runs").update({ results }).eq("id", run.id);
      if (progressError) throw new Error("Could not persist sync progress.");
    }

    const finishError = await finishRun("completed");
    const auditError = await writeAudit("gbizinfo_sync_completed", {
      run_id: run.id, page, limit, results, total_fetched: totalFetched, total_imported: totalImported,
    });
    if (finishError) return json(req, { error: "Sync finished, but its run record could not be finalized." }, 500);
    return json(req, {
      ok: true, run_id: run.id, page, limit, total_fetched: totalFetched,
      total_imported: totalImported, results, audit_warning: Boolean(auditError),
    });
  } catch (error) {
    const message = error instanceof Error ? error.message : "Unexpected sync failure.";
    const status = results.length ? "partial_failure" : "failed";
    await finishRun(status, message);
    await writeAudit("gbizinfo_sync_" + status, {
      run_id: run.id, page, limit, results, total_fetched: totalFetched, total_imported: totalImported,
      error_summary: message,
    });
    return json(req, {
      error: results.length ? "Sync partially completed. Review the sync run before retrying." : "Sync failed. Review the sync run before retrying.",
      run_id: run.id,
      results,
    }, 502);
  }
});

function corsHeaders(req: Request): Record<string, string> {
  const origin = req.headers.get("Origin") ?? "";
  const allowed = ALLOWED_ORIGINS.has(origin);
  return {
    ...(allowed ? { "Access-Control-Allow-Origin": origin } : {}),
    "Vary": "Origin",
    "Access-Control-Allow-Headers": "authorization, x-client-info, apikey, content-type",
    "Access-Control-Allow-Methods": "POST, OPTIONS",
  };
}

function json(req: Request, body: unknown, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { ...corsHeaders(req), "Content-Type": "application/json" },
  });
}
