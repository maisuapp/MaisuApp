"use client";

import { useEffect, useState } from "react";
import { createClient } from "@/lib/supabase/client";

type Application = {
  id: string;
  user_id: string;
  business_name: string;
  category: string;
  city: string;
  description: string;
  contact_phone: string | null;
  status: "pending" | "approved" | "rejected" | "suspended";
  created_at: string;
};

export default function AdminPage() {
  const [loading, setLoading] = useState(true);
  const [authorized, setAuthorized] = useState(false);
  const [rows, setRows] = useState<Application[]>([]);
  const [error, setError] = useState("");
  const supabase = createClient();

  async function refresh() {
    if (!supabase) { setError("Supabase não configurado."); setLoading(false); return; }
    const { data: userData } = await supabase.auth.getUser();
    if (!userData.user || userData.user.app_metadata?.role !== "admin") {
      setAuthorized(false);
      setLoading(false);
      return;
    }
    setAuthorized(true);
    const { data, error: queryError } = await supabase
      .from("provider_applications")
      .select("id,user_id,business_name,category,city,description,contact_phone,status,created_at")
      .order("created_at", { ascending: false });
    if (queryError) setError(queryError.message);
    else setRows((data ?? []) as Application[]);
    setLoading(false);
  }

  useEffect(() => { void refresh(); }, []);

  async function updateStatus(id: string, status: Application["status"]) {
    if (!supabase) return;
    setError("");
    const { error: updateError } = await supabase
      .from("provider_applications")
      .update({ status, reviewed_at: new Date().toISOString(), updated_at: new Date().toISOString() })
      .eq("id", id);
    if (updateError) setError(updateError.message);
    else await refresh();
  }

  return <main className="admin-shell">
    <header className="admin-header"><a href="/">← MaisuApp</a><strong>Administração de profissionais</strong></header>
    <section className="admin-content">
      <p className="eyebrow eyebrow-muted">MAISUAPP · ADMIN</p>
      <h1>Solicitações de profissionais</h1>
      <p>Revise os dados antes de aprovar a publicação de um perfil.</p>
      {loading ? <p>Carregando...</p> : !authorized ? <div className="admin-empty">Acesso restrito. Entre com uma conta administrativa autorizada.</div> : rows.length === 0 ? <div className="admin-empty">Nenhuma solicitação recebida.</div> : <div className="admin-list">
        {rows.map(row => <article className="admin-card" key={row.id}>
          <div className="admin-card-top"><div><h2>{row.business_name}</h2><span>{row.category} · {row.city}</span></div><b className={"admin-status status-" + row.status}>{row.status}</b></div>
          <p>{row.description}</p>
          <small>{row.contact_phone || "Telefone não informado"} · {new Date(row.created_at).toLocaleString("ja-JP")}</small>
          <div className="admin-actions">
            <button type="button" onClick={() => updateStatus(row.id,"approved")}>Aprovar</button>
            <button type="button" onClick={() => updateStatus(row.id,"rejected")}>Rejeitar</button>
            <button type="button" onClick={() => updateStatus(row.id,"suspended")}>Suspender</button>
            {row.status !== "pending" && <button type="button" onClick={() => updateStatus(row.id,"pending")}>Voltar para análise</button>}
          </div>
        </article>)}
      </div>}
      {error && <p className="form-error">{error}</p>}
    </section>
  </main>;
}
