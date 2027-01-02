import { createClient } from "npm:@supabase/supabase-js@2";

const corsHeaders = {
  "Access-Control-Allow-Origin": "*",
  "Access-Control-Allow-Headers": "authorization, x-client-info, apikey, content-type",
  "Access-Control-Allow-Methods": "POST, OPTIONS",
};

const PREFECTURES = new Set(["31", "32", "33", "34", "35"]);
const CORPORATE_TYPES = "301,302,303,304,305,399,401,499";

Deno.serve(async (req: Request) => {
  if (req.method === "OPTIONS") return new Response("ok", { headers: corsHeaders });
  if (req.method !== "POST") return json({ error: "Method not allowed" }, 405);

  const supabaseUrl = Deno.env.get("SUPABASE_URL");
  const anonKey = Deno.env.get("SUPABASE_ANON_KEY");
  const serviceRoleKey = Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");
  const gbizToken = Deno.env.get("GBIZINFO_API_TOKEN");
  if (!supabaseUrl || !anonKey || !serviceRoleKey) return json({ error: "Supabase function environment is incomplete." }, 500);
  if (!gbizToken) return json({ error: "GBIZINFO_API_TOKEN is not configured in Supabase Edge Function secrets." }, 503);

  const authorization = req.headers.get("Authorization");
  if (!authorization?.startsWith("Bearer ")) return json({ error: "Authentication required." }, 401);
  const userClient = createClient(supabaseUrl, anonKey, {
    global: { headers: { Authorization: authorization } },
    auth: { persistSession: false, autoRefreshToken: false },
  });
  const { data: authData, error: authError } = await userClient.auth.getUser();
  const user = authData.user;
  if (authError || !user || user.app_metadata?.role !== "admin") return json({ error: "Administrator access required." }, 403);

  let body: { prefectures?: string[]; page?: number; limit?: number } = {};
  try { body = await req.json(); } catch { body = {}; }
  const prefectures = body.prefectures?.length ? body.prefectures : ["31", "32", "33", "34", "35"];
  if (prefectures.some((code) => !PREFECTURES.has(code))) return json({ error: "Only Chugoku prefecture codes 31–35 are supported." }, 400);
  const page = Math.min(10, Math.max(1, Number(body.page) || 1));
  const limit = Math.min(100, Math.max(1, Number(body.limit) || 100));

  const admin = createClient(supabaseUrl, serviceRoleKey, {
    auth: { persistSession: false, autoRefreshToken: false },
  });
  const results: Array<{ prefecture: string; fetched: number; imported: number; skipped: number }> = [];
  let totalImported = 0;
  let totalFetched = 0;

  for (const prefecture of prefectures) {
    const url = new URL("https://api.info.gbiz.go.jp/hojin/v2/hojin");
    url.searchParams.set("prefecture", prefecture);
    url.searchParams.set("corporate_type", CORPORATE_TYPES);
    url.searchParams.set("exist_flg", "true");
    url.searchParams.set("page", String(page));
    url.searchParams.set("limit", String(limit));

    const response = await fetch(url, {
      headers: { "X-hojinInfo-api-token": gbizToken, Accept: "application/json" },
      signal: AbortSignal.timeout(45000),
    });
    if (!response.ok) return json({ error: `gBizINFO returned HTTP ${response.status} for prefecture ${prefecture}; previous prefectures may already have synced.`, results }, 502);

    const payload = await response.json();
    const records = Array.isArray(payload?.["hojin-infos"]) ? payload["hojin-infos"] : [];
    totalFetched += records.length;

    const candidates = records
      .filter((record: Record<string, unknown>) =>
        /^\d{13}$/.test(String(record.corporate_number ?? "")) &&
        Boolean(record.name) &&
        Boolean(record.location) &&
        String(record.status ?? "-") === "-" &&
        Number(record.number_of_activity ?? 0) > 0
      )
      .map((record: Record<string, unknown>) => ({
        corporate_number: String(record.corporate_number),
        company_name: String(record.name),
        company_name_en: record.name_en ? String(record.name_en) : null,
        postal_code: record.postal_code ? String(record.postal_code) : null,
        prefecture_code: prefecture,
        address: String(record.location),
        corporate_status: record.status ? String(record.status) : null,
        activity_count: Number(record.number_of_activity ?? 0),
        source_name: "gBizINFO",
        source_updated_at: record.update_date ? String(record.update_date) : null,
        source_collected_at: new Date().toISOString(),
        last_synced_at: new Date().toISOString(),
        source_metadata: {
          source: "gBizINFO / METI",
          api_version: "v2",
          import_scope: "corporate_basic_data_only",
          corporate_type_filter: CORPORATE_TYPES,
          exist_flg: true,
          prefecture_code: prefecture,
          manual_review_required: true,
          publication: "not_public_until_independent_review",
        },
      }));

    if (candidates.length) {
      const { error } = await admin.from("business_directory_candidates").upsert(candidates, { onConflict: "corporate_number" });
      if (error) return json({ error: `Supabase import failed for prefecture ${prefecture}: ${error.message}`, results }, 500);
    }
    const imported = candidates.length;
    totalImported += imported;
    results.push({ prefecture, fetched: records.length, imported, skipped: records.length - imported });
  }

  await admin.from("admin_audit_logs").insert({
    actor_user_id: user.id,
    action: "gbizinfo_sync_completed",
    entity_type: "business_directory_candidate_batch",
    entity_id: null,
    details: { page, limit, results, total_fetched: totalFetched, total_imported: totalImported },
  });

  return json({ ok: true, page, limit, total_fetched: totalFetched, total_imported: totalImported, results });
});

function json(body: unknown, status = 200) {
  return new Response(JSON.stringify(body), {
    status,
    headers: { ...corsHeaders, "Content-Type": "application/json" },
  });
}
