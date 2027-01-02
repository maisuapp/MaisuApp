"use client";

import { useCallback, useEffect, useMemo, useState, type FormEvent } from "react";
import { createClient } from "@/lib/supabase/client";

type Application = {
  id: string; user_id: string; business_name: string; category: string; city: string;
  description: string; contact_phone: string | null;
  status: "pending" | "approved" | "rejected" | "suspended"; created_at: string;
};
type Profile = {
  id: string; full_name: string; email: string | null; phone: string | null;
  account_type: "customer" | "provider"; acquisition_source: string; campaign_code: string | null; created_at: string;
};
type Audit = {
  id: string; action: string; entity_type: string; entity_id: string | null;
  details: Record<string, unknown>; created_at: string;
};
type Service = { id: string; provider_id: string; service_name: string; category: string; description: string; service_area: string; status: "pending" | "approved" | "rejected" | "suspended"; is_active: boolean; created_at: string };
type DirectoryCandidate = { id: string; corporate_number: string; company_name: string; company_name_en: string | null; postal_code: string | null; prefecture_code: string; address: string; corporate_status: string | null; activity_count: number; review_status: "pending" | "relevant" | "not_relevant" | "needs_enrichment"; service_category: string | null; review_notes: string | null; source_updated_at: string | null; created_at: string };
type Section = "overview" | "providers" | "services" | "directory" | "users" | "analytics" | "finance" | "marketing" | "support" | "settings";

const sections: { id: Section; label: string; icon: string }[] = [
  { id: "overview", label: "Visão geral", icon: "▦" },
  { id: "providers", label: "Profissionais", icon: "◇" },
  { id: "services", label: "Serviços publicados", icon: "▤" },
  { id: "directory", label: "Empresas gBizINFO", icon: "⌕" },
  { id: "users", label: "Usuários", icon: "♙" },
  { id: "analytics", label: "Analytics e tráfego", icon: "↗" },
  { id: "finance", label: "Financeiro", icon: "¥" },
  { id: "marketing", label: "Marketing", icon: "◎" },
  { id: "support", label: "Suporte", icon: "✉" },
  { id: "settings", label: "Configurações", icon: "⚙" },
];

export default function AdminPage() {
  const supabase = createClient();
  const [loading, setLoading] = useState(true);
  const [authorized, setAuthorized] = useState(false);
  const [adminId, setAdminId] = useState("");
  const [section, setSection] = useState<Section>("overview");
  const [applications, setApplications] = useState<Application[]>([]);
  const [services, setServices] = useState<Service[]>([]);
  const [directoryCandidates, setDirectoryCandidates] = useState<DirectoryCandidate[]>([]);
  const [candidateStatusFilter, setCandidateStatusFilter] = useState("pending");
  const [syncBusy, setSyncBusy] = useState(false);
  const [syncPage, setSyncPage] = useState(1);
  const [profiles, setProfiles] = useState<Profile[]>([]);
  const [audit, setAudit] = useState<Audit[]>([]);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [busyId, setBusyId] = useState("");
  const [loginEmail, setLoginEmail] = useState("");
  const [loginPassword, setLoginPassword] = useState("");
  const [loginBusy, setLoginBusy] = useState(false);
  const [loginError, setLoginError] = useState("");

  const refresh = useCallback(async () => {
    if (!supabase) { setError("Supabase não configurado."); setLoading(false); return; }
    setError("");
    const { data: authData, error: authError } = await supabase.auth.getUser();
    const user = authData.user;
    if (authError || !user || user.app_metadata?.role !== "admin") {
      setAuthorized(false); setLoading(false); return;
    }
    setAdminId(user.id);
    setAuthorized(true);
    const [appResult, profileResult, auditResult, serviceResult, candidateResult] = await Promise.all([
      supabase.from("provider_applications").select("id,user_id,business_name,category,city,description,contact_phone,status,created_at").order("created_at", { ascending: false }),
      supabase.from("profiles").select("id,full_name,email,phone,account_type,acquisition_source,campaign_code,created_at").order("created_at", { ascending: false }).limit(500),
      supabase.from("admin_audit_logs").select("id,action,entity_type,entity_id,details,created_at").order("created_at", { ascending: false }).limit(12),
      supabase.from("provider_services").select("id,provider_id,service_name,category,description,service_area,status,is_active,created_at").order("created_at", { ascending: false }),
      supabase.from("business_directory_candidates").select("id,corporate_number,company_name,company_name_en,postal_code,prefecture_code,address,corporate_status,activity_count,review_status,service_category,review_notes,source_updated_at,created_at").order("prefecture_code").order("company_name").limit(1000),
    ]);
    if (appResult.error) setError(appResult.error.message);
    else setApplications((appResult.data ?? []) as Application[]);
    if (profileResult.error) setError(profileResult.error.message);
    else setProfiles((profileResult.data ?? []) as Profile[]);
    if (auditResult.error) setError(auditResult.error.message);
    else setAudit((auditResult.data ?? []) as Audit[]);
    if (serviceResult.error) setError(serviceResult.error.message);
    else setServices((serviceResult.data ?? []) as Service[]);
    if (candidateResult.error) setError(candidateResult.error.message);
    else setDirectoryCandidates((candidateResult.data ?? []) as DirectoryCandidate[]);
    setLoading(false);
  }, [supabase]);

  useEffect(() => { void refresh(); }, [refresh]);

  async function handleAdminLogin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!supabase) return;
    setLoginBusy(true); setLoginError("");
    const { data, error: signInError } = await supabase.auth.signInWithPassword({ email: loginEmail.trim(), password: loginPassword });
    if (signInError || !data.user) {
      setLoginError("Não foi possível entrar. Verifique o e-mail e a senha.");
      setLoginBusy(false);
      return;
    }
    setLoginPassword("");
    if (data.user.app_metadata?.role !== "admin") {
      setLoginError("Esta conta não possui permissão administrativa.");
      setLoginBusy(false);
      return;
    }
    await refresh();
    setLoginBusy(false);
  }

  async function updateStatus(row: Application, status: Application["status"]) {
    if (!supabase || !adminId) return;
    setBusyId(row.id); setError(""); setNotice("");
    const { error: updateError } = await supabase.from("provider_applications")
      .update({ status, reviewed_at: new Date().toISOString(), updated_at: new Date().toISOString() }).eq("id", row.id);
    if (updateError) setError(updateError.message);
    else {
      const { error: logError } = await supabase.from("admin_audit_logs").insert({
        actor_user_id: adminId, action: "provider_status_changed", entity_type: "provider_application",
        entity_id: row.id, details: { business_name: row.business_name, previous_status: row.status, new_status: status },
      });
      if (logError) setError("Status atualizado, mas o registro de auditoria falhou: " + logError.message);
      else setNotice("Status atualizado e ação registrada no histórico.");
      await refresh();
    }
    setBusyId("");
  }

  async function syncGbizInfo() {
    if (!supabase || syncBusy) return;
    setSyncBusy(true); setError(""); setNotice("");
    try {
      const { data, error: syncError } = await supabase.functions.invoke("gbizinfo-sync", {
        body: { prefectures: ["31", "32", "33", "34", "35"], page: syncPage, limit: 100 },
      });
      if (syncError) setError(syncError.message);
      else if (!data?.ok) {
        setError(data?.error ?? "A sincronização não foi concluída.");
        if (data?.results?.length) await refresh();
      } else {
        setNotice(`Página ${syncPage} concluída: ${data.total_imported} candidatos importados/atualizados de ${data.total_fetched} registros consultados.${data.audit_warning ? " Atenção: o log complementar precisa ser verificado." : ""}`);
        setCandidateStatusFilter("pending");
        setSyncPage(current => current >= 10 ? 1 : current + 1);
        await refresh();
      }
    } catch {
      setError("Falha ao comunicar com o serviço gBizINFO. Verifique a conexão e tente novamente.");
    } finally {
      setSyncBusy(false);
    }
  }

  async function updateCandidateReview(row: DirectoryCandidate, review_status: DirectoryCandidate["review_status"]) {
    if (!supabase || !adminId) return;
    setBusyId(row.id); setError(""); setNotice("");
    try {
      const { error: reviewError } = await supabase.rpc("review_business_directory_candidate", {
        p_candidate_id: row.id,
        p_review_status: review_status,
        p_service_category: row.service_category,
        p_review_notes: row.review_notes,
      });
      if (reviewError) setError(reviewError.message);
      else {
        setNotice("Triagem registrada com histórico auditável. A empresa continua fora do catálogo público.");
        await refresh();
      }
    } catch {
      setError("Não foi possível salvar a triagem. Tente novamente.");
    } finally {
      setBusyId("");
    }
  }

  async function updateServiceStatus(row: Service, status: Service["status"]) {
    if (!supabase || !adminId) return;
    setBusyId(row.id); setError(""); setNotice("");
    const { error: updateError } = await supabase.from("provider_services").update({ status, reviewed_at: new Date().toISOString(), updated_at: new Date().toISOString() }).eq("id", row.id);
    if (updateError) setError(updateError.message);
    else {
      const { error: logError } = await supabase.from("admin_audit_logs").insert({
        actor_user_id: adminId, action: "provider_service_status_changed", entity_type: "provider_service",
        entity_id: row.id, details: { service_name: row.service_name, previous_status: row.status, new_status: status },
      });
      if (logError) setError("Status atualizado, mas o registro de auditoria falhou: " + logError.message);
      else setNotice("Status do serviço atualizado e registrado no histórico.");
      await refresh();
    }
    setBusyId("");
  }

  const pending = applications.filter(row => row.status === "pending").length;
  const approved = applications.filter(row => row.status === "approved").length;
  const pendingCandidates = directoryCandidates.filter(row => row.review_status === "pending").length;
  const customers = profiles.filter(row => row.account_type === "customer").length;
  const providers = profiles.filter(row => row.account_type === "provider").length;
  const partnerCustomers = profiles.filter(row => row.account_type === "customer" && row.campaign_code === "partner_shimane_2027").length;
  const filteredApplications = useMemo(() => applications.filter(row =>
    (statusFilter === "all" || row.status === statusFilter) &&
    [row.business_name, row.category, row.city, row.description].join(" ").toLowerCase().includes(search.toLowerCase())
  ), [applications, statusFilter, search]);
  const filteredProfiles = useMemo(() => profiles.filter(row =>
    [row.full_name, row.email ?? "", row.phone ?? "", row.account_type].join(" ").toLowerCase().includes(search.toLowerCase())
  ), [profiles, search]);
  const filteredCandidates = useMemo(() => directoryCandidates.filter(row =>
    (candidateStatusFilter === "all" || row.review_status === candidateStatusFilter) &&
    [row.company_name, row.company_name_en ?? "", row.corporate_number, row.address, row.prefecture_code].join(" ").toLowerCase().includes(search.toLowerCase())
  ), [directoryCandidates, candidateStatusFilter, search]);

  if (loading) return <main className="admin-shell"><div className="admin-loading">Carregando MaisuApp Admin Center...</div></main>;
  if (!authorized) return <main className="admin-shell"><div className="admin-access"><span className="admin-brand-mini">MAISUAPP · ADMIN</span><h1>Acesso restrito</h1><p>Entre com a conta administrativa para abrir o painel de gestão.</p><a className="admin-primary" href="/?admin_login=1">Entrar como administrador</a><a className="admin-access-back" href="/">Voltar ao MaisuApp</a></div></main>;

  return <main className="admin-shell">
    <aside className="admin-sidebar">
      <a className="admin-brand" href="/"><span className="admin-brand-symbol">M</span><span>MaisuApp<small>ADMIN CENTER</small></span></a>
      <div className="admin-nav-label">GESTÃO DA PLATAFORMA</div>
      <nav>{sections.map(item => <button key={item.id} className={section === item.id ? "admin-nav-item active" : "admin-nav-item"} onClick={() => { setSection(item.id); setSearch(""); }}><span>{item.icon}</span>{item.label}{item.id === "providers" && pending > 0 && <b>{pending}</b>}{item.id === "directory" && pendingCandidates > 0 && <b>{pendingCandidates}</b>}</button>)}</nav>
      <div className="admin-sidebar-bottom"><span className="admin-online-dot"/> Sistema conectado <a href="/">← Voltar ao site</a></div>
    </aside>

    <section className="admin-main">
      <header className="admin-topbar"><div><span className="admin-mobile-brand">MAISUAPP ADMIN</span><span className="admin-top-context">Centro de comando / {sections.find(x => x.id === section)?.label}</span></div><div className="admin-top-right"><span>Administrador</span><button onClick={() => void refresh()}>↻ Atualizar</button></div></header>
      <div className="admin-page-content">
        {error && <div className="admin-alert error">{error}</div>}
        {notice && <div className="admin-alert success">{notice}</div>}

        {section === "overview" && <>
          <div className="admin-page-heading"><div><span className="admin-eyebrow">VISÃO EXECUTIVA</span><h1>Visão geral</h1><p>Acompanhe os principais indicadores operacionais do MaisuApp.</p></div><span className="admin-live"><i/> DADOS DO SUPABASE</span></div>
          <div className="admin-kpi-grid">
            <article className="admin-kpi"><span>Usuários cadastrados</span><strong>{profiles.length}</strong><small>{customers} clientes · {providers} profissionais</small></article>
            <article className="admin-kpi"><span>Profissionais aprovados</span><strong>{approved}</strong><small>Perfis liberados para publicação</small></article>
            <article className="admin-kpi"><span>Aguardando análise</span><strong>{pending}</strong><small>Solicitações pendentes</small></article>
            <article className="admin-kpi"><span>Solicitações totais</span><strong>{applications.length}</strong><small>Todos os status</small></article>
            <article className="admin-kpi"><span>Empresas gBizINFO</span><strong>{directoryCandidates.length}</strong><small>{pendingCandidates} aguardando triagem</small></article>
            <article className="admin-kpi"><span>Clientes — parceiro Shimane</span><strong>{partnerCustomers}</strong><small>Cadastros voluntários atribuídos à campanha</small></article>
          </div>
          <div className="admin-overview-grid">
            <section className="admin-panel"><div className="admin-panel-heading"><div><h2>Últimas solicitações</h2><p>Cadastros profissionais recentes</p></div><button onClick={() => setSection("providers")}>Ver todos →</button></div>
              {applications.slice(0,5).length ? applications.slice(0,5).map(row => <div className="admin-mini-row" key={row.id}><div><b>{row.business_name}</b><small>{row.city} · {row.category}</small></div><span className={"admin-status status-" + row.status}>{row.status}</span></div>) : <p className="admin-muted">Nenhuma solicitação encontrada.</p>}
            </section>
            <section className="admin-panel"><div className="admin-panel-heading"><div><h2>Atividade administrativa</h2><p>Últimas ações registradas</p></div></div>
              {audit.length ? audit.slice(0,6).map(item => <div className="admin-audit-row" key={item.id}><span className="admin-audit-dot"/><div><b>{item.action.replaceAll("_"," ")}</b><small>{item.entity_type} · {new Date(item.created_at).toLocaleString("pt-BR")}</small></div></div>) : <p className="admin-muted">O histórico começará a ser preenchido conforme as ações administrativas forem realizadas.</p>}
            </section>
          </div>
          <section className="admin-panel admin-coming"><div><h2>Próximos módulos</h2><p>Os módulos abaixo estão planejados, mas ainda não recebem dados porque suas integrações não foram configuradas.</p></div><div className="admin-module-grid">{["Analytics e tráfego","Financeiro e pagamentos","Marketing e campanhas","Suporte e atendimento"].map(x => <div key={x}><span>◷</span><b>{x}</b><small>Integração pendente</small></div>)}</div></section>
        </>}

        {section === "providers" && <>
          <div className="admin-page-heading"><div><span className="admin-eyebrow">CADASTRO E QUALIDADE</span><h1>Profissionais</h1><p>Revise solicitações e gerencie a situação dos perfis profissionais.</p></div></div>
          <div className="admin-filterbar"><input value={search} onChange={e => setSearch(e.target.value)} placeholder="Buscar nome, categoria ou cidade..." /><select value={statusFilter} onChange={e => setStatusFilter(e.target.value)}><option value="all">Todos os status</option><option value="pending">Pendente</option><option value="approved">Aprovado</option><option value="rejected">Rejeitado</option><option value="suspended">Suspenso</option></select></div>
          <div className="admin-provider-list">{filteredApplications.length ? filteredApplications.map(row => <article className="admin-provider-card" key={row.id}><div className="admin-provider-top"><div><h2>{row.business_name}</h2><span>{row.category} · {row.city}</span></div><span className={"admin-status status-" + row.status}>{row.status}</span></div><p>{row.description}</p><small>{row.contact_phone || "Telefone não informado"} · {new Date(row.created_at).toLocaleString("pt-BR")}</small><div className="admin-actions"><button disabled={busyId === row.id} onClick={() => void updateStatus(row,"approved")}>Aprovar</button><button disabled={busyId === row.id} onClick={() => void updateStatus(row,"rejected")}>Rejeitar</button><button disabled={busyId === row.id} onClick={() => void updateStatus(row,"suspended")}>Suspender</button>{row.status !== "pending" && <button disabled={busyId === row.id} onClick={() => void updateStatus(row,"pending")}>Voltar para análise</button>}</div></article>) : <div className="admin-empty">Nenhuma solicitação corresponde à busca.</div>}</div>
        </>}

        {section === "services" && <>
          <div className="admin-page-heading"><div><span className="admin-eyebrow">CATÁLOGO E QUALIDADE</span><h1>Serviços publicados</h1><p>Analise cada anúncio enviado pelos profissionais antes da publicação.</p></div></div>
          <div className="admin-user-summary"><div><b>{services.length}</b><span>Serviços cadastrados</span></div><div><b>{services.filter(x => x.status === "pending").length}</b><span>Aguardando análise</span></div><div><b>{services.filter(x => x.status === "approved").length}</b><span>Aprovados</span></div></div>
          <div className="admin-provider-list">{services.length ? services.map(row => <article className="admin-provider-card" key={row.id}><div className="admin-provider-top"><div><h2>{row.service_name}</h2><span>{row.category} · {row.service_area}</span></div><span className={"admin-status status-" + row.status}>{row.status}</span></div><p>{row.description}</p><small>Prestador: {row.provider_id.slice(0,8)}… · {row.is_active ? "Anúncio ativo" : "Anúncio pausado"} · {new Date(row.created_at).toLocaleString("pt-BR")}</small><div className="admin-actions"><button disabled={busyId === row.id} onClick={() => void updateServiceStatus(row,"approved")}>Aprovar</button><button disabled={busyId === row.id} onClick={() => void updateServiceStatus(row,"rejected")}>Rejeitar</button><button disabled={busyId === row.id} onClick={() => void updateServiceStatus(row,"suspended")}>Suspender</button>{row.status !== "pending" && <button disabled={busyId === row.id} onClick={() => void updateServiceStatus(row,"pending")}>Voltar para análise</button>}</div></article>) : <div className="admin-empty">Nenhum serviço cadastrado ainda.</div>}</div>
        </>}

        {section === "directory" && <>
          <div className="admin-page-heading"><div><span className="admin-eyebrow">FONTE OFICIAL · METI / GBIZINFO</span><h1>Empresas candidatas</h1><p>Registros empresariais de Chūgoku para triagem. Nenhuma empresa desta fila aparece automaticamente no catálogo público.</p></div><div className="admin-sync-controls"><label>Página API<select value={syncPage} onChange={e => setSyncPage(Number(e.target.value))} disabled={syncBusy}>{Array.from({length:10},(_,i)=>i+1).map(page=><option key={page} value={page}>{page} / 10</option>)}</select></label><button className="admin-primary" disabled={syncBusy} onClick={() => void syncGbizInfo()}>{syncBusy ? "Sincronizando..." : "↻ Sincronizar 5 províncias"}</button></div></div>
          <div className="admin-user-summary">
            <div><b>{directoryCandidates.length}</b><span>Candidatos importados</span></div>
            <div><b>{pendingCandidates}</b><span>Aguardando triagem</span></div>
            <div><b>{directoryCandidates.filter(x => x.review_status === "relevant").length}</b><span>Potencial confirmado</span></div>
            <div><b>{directoryCandidates.filter(x => x.review_status === "needs_enrichment").length}</b><span>Pesquisar melhor</span></div>
          </div>
          <div className="admin-filterbar">
            <input value={search} onChange={e => setSearch(e.target.value)} placeholder="Buscar empresa,法人番号, cidade ou endereço..." />
            <select value={candidateStatusFilter} onChange={e => setCandidateStatusFilter(e.target.value)}>
              <option value="pending">Aguardando triagem</option><option value="relevant">Potencial confirmado</option><option value="needs_enrichment">Pesquisar melhor</option><option value="not_relevant">Não relevante</option><option value="all">Todos os status</option>
            </select>
          </div>
          <div className="admin-provider-list">{filteredCandidates.length ? filteredCandidates.map(row => <article className="admin-provider-card" key={row.id}>
            <div className="admin-provider-top"><div><h2>{row.company_name}</h2><span>{row.prefecture_code} · {row.address}</span></div><span className={"admin-status status-" + (row.review_status === "relevant" ? "approved" : row.review_status === "not_relevant" ? "rejected" : row.review_status === "needs_enrichment" ? "suspended" : "pending")}>{row.review_status === "pending" ? "Aguardando triagem" : row.review_status === "relevant" ? "Potencial confirmado" : row.review_status === "not_relevant" ? "Não relevante" : "Pesquisar melhor"}</span></div>
            {row.company_name_en && <p>{row.company_name_en}</p>}
            <small>法人番号: {row.corporate_number} · CEP: {row.postal_code || "—"} · Atividades gBizINFO: {row.activity_count} · Atualização da fonte: {row.source_updated_at ? new Date(row.source_updated_at).toLocaleDateString("ja-JP") : "—"}</small>
            {row.corporate_status && row.corporate_status !== "-" && <small>Situação cadastral informada pela fonte: {row.corporate_status}</small>}
            <div className="admin-candidate-fields">
              <label>Categoria confirmada após verificação
                <select value={row.service_category ?? ""} onChange={e => setDirectoryCandidates(prev => prev.map(x => x.id === row.id ? { ...x, service_category: e.target.value || null } : x))}>
                  <option value="">Selecione uma categoria</option>
                  {["Casa & reformas","Automotivo","Idiomas & apoio","Tecnologia","Aulas & cursos","Limpeza","Beleza & bem-estar","Transporte","Alimentação","Serviços profissionais","Outros serviços"].map(category => <option key={category} value={category}>{category}</option>)}
                </select>
              </label>
              <label>Notas da verificação
                <textarea rows={2} maxLength={2000} value={row.review_notes ?? ""} onChange={e => setDirectoryCandidates(prev => prev.map(x => x.id === row.id ? { ...x, review_notes: e.target.value } : x))} placeholder="Site consultado, serviço confirmado, telefone público, data da verificação..."/>
              </label>
            </div>
            <div className="admin-actions">
              <button disabled={busyId === row.id || row.review_status === "relevant" || !row.service_category} onClick={() => void updateCandidateReview(row,"relevant")}>Confirmar potencial</button>
              <button disabled={busyId === row.id || row.review_status === "needs_enrichment"} onClick={() => void updateCandidateReview(row,"needs_enrichment")}>Pesquisar melhor</button>
              <button disabled={busyId === row.id || row.review_status === "not_relevant"} onClick={() => void updateCandidateReview(row,"not_relevant")}>Não é prestador</button>
              {row.review_status !== "pending" && <button disabled={busyId === row.id} onClick={() => void updateCandidateReview(row,"pending")}>Voltar para pendente</button>}
            </div>
          </article>) : <div className="admin-empty">Nenhum candidato corresponde ao filtro.</div>}</div>
          <p className="admin-footnote">Fonte: gBizINFO / METI. A presença no cadastro empresarial e a existência de informações de atividade não comprovam que a empresa presta serviços ao consumidor. A publicação exige verificação independente, classificação e revisão dos direitos de uso.</p>
        </>}

        {section === "users" && <>
          <div className="admin-page-heading"><div><span className="admin-eyebrow">CONTAS E ACESSOS</span><h1>Usuários</h1><p>Diretório de contas cadastradas no MaisuApp.</p></div></div>
          <div className="admin-user-summary"><div><b>{profiles.length}</b><span>Contas listadas</span></div><div><b>{customers}</b><span>Clientes</span></div><div><b>{providers}</b><span>Profissionais</span></div></div>
          <div className="admin-filterbar"><input value={search} onChange={e => setSearch(e.target.value)} placeholder="Buscar por nome, e-mail ou telefone..." /></div>
          <div className="admin-table-wrap"><table className="admin-table"><thead><tr><th>Usuário</th><th>Contato</th><th>Tipo de conta</th><th>Origem</th><th>Cadastro</th></tr></thead><tbody>{filteredProfiles.map(row => <tr key={row.id}><td><b>{row.full_name}</b><small>{row.id.slice(0,8)}…</small></td><td>{row.email || "—"}<small>{row.phone || "Telefone não informado"}</small></td><td><span className="admin-type-pill">{row.account_type === "provider" ? "Profissional" : "Cliente"}</span></td><td>{row.campaign_code === "partner_shimane_2027" ? "Parceiro · Shimane" : "Direto"}</td><td>{new Date(row.created_at).toLocaleDateString("pt-BR")}</td></tr>)}</tbody></table>{filteredProfiles.length === 0 && <div className="admin-empty">Nenhum usuário encontrado.</div>}</div>
          <p className="admin-footnote">A lista mostra até 500 contas mais recentes. Ações de bloqueio, edição e exclusão serão habilitadas após a implementação dos controles de ciclo de vida e auditoria.</p>
        </>}

        {(["analytics","finance","marketing","support","settings"] as Section[]).includes(section) && <section className="admin-placeholder"><span className="admin-placeholder-icon">{sections.find(x => x.id === section)?.icon}</span><span className="admin-eyebrow">MÓDULO PLANEJADO</span><h1>{sections.find(x => x.id === section)?.label}</h1><p>Este módulo faz parte da arquitetura do MaisuApp Admin Center, mas ainda não está conectado a uma fonte de dados operacional.</p><div className="admin-placeholder-note"><b>Não há indicadores fictícios nesta tela.</b><span>A integração e as regras de negócio serão implementadas antes de exibir dados ou habilitar ações.</span></div></section>}
      </div>
    </section>
  </main>;
}
