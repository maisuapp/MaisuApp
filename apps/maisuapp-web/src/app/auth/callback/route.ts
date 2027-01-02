import { NextRequest, NextResponse } from "next/server";
import { createClient } from "@/lib/supabase/server";

export async function GET(request: NextRequest) {
  const url = new URL(request.url);
  const code = url.searchParams.get("code");

  if (code) {
    const supabase = await createClient();
    if (supabase) {
      const { error } = await supabase.auth.exchangeCodeForSession(code);
      if (!error) { const next = url.searchParams.get("next"); const destination = next && next.startsWith("/") && !next.startsWith("//") ? next : "/auth/confirmed"; return NextResponse.redirect(new URL(destination, url.origin)); }
    }
  }

  return NextResponse.redirect(new URL("/auth/confirmation-error", url.origin));
}
