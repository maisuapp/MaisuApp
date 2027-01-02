"use client";

import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { createClient } from "@/lib/supabase/client";

type Service = {
  id: string; provider_id: string; service_name: string; category: string;
  description: string; service_area: string; price_amount: number | null;
  price_type: "fixed" | "hourly" | "starting_at" | "quote";
  delivery_mode: "onsite" | "remote" | "both"; status: "pending" | "approved" | "rejected" | "suspended";
  is_active: boolean; created_at: string;
};
type Application = { business_name: string; status: string; city: string; category: string };
type RequestRow={id:string;customer_id:string;service_id:string;message:string;preferred_date:string|null;status:string;created_at:string;provider_services?:{service_name:string}|null};
type MessageRow={id:string;request_id:string;sender_id:string;body:string;created_at:string};

const emptyForm = { service_name: "", category: "Casa & reformas", description: "", service_area: "Izumo, Shimane", price_amount: "", price_type: "quote" as Service["price_type"], delivery_mode: "both" as Service["delivery_mode"] };

export default function ProfessionalDashboard() {
  const supabase = useMemo(() => createClient(), []);
  const [userId, setUserId] = useState("");
  const [email, setEmail] = useState("");
  const [application, setApplication] = useState<Application | null>(null);
  const [services, setServices] = useState<Service[]>([]);
  const [requests,setRequests]=useState<RequestRow[]>([]);
  const [selectedRequest,setSelectedRequest]=useState("");
  const [requestMessages,setRequestMessages]=useState<MessageRow[]>([]);
  const [reply,setReply]=useState("");
  const [form, setForm] = useState(emptyForm);
  const [editingId, setEditingId] = useState("");
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  const refresh = useCallback(async () => {
    if (!supabase) return;
    setLoading(true); setError("");
    const { data: auth } = await supabase.auth.getUser();
    if (!auth.user) { window.location.assign("/?login=1"); return; }
    setUserId(auth.user.id); setEmail(auth.user.email ?? "");
    const [{ data: profile }, { data: app }, { data: rows, error: rowsError }, {data: requestRows,error:requestError}] = await Promise.all([
      supabase.from("profiles").select("account_type").eq("id", auth.user.id).maybeSingle(),
      supabase.from("provider_applications").select("business_name,status,city,category").eq("user_id", auth.user.id).maybeSingle(),
      supabase.from("provider_services").select("id,provider_id,service_name,category,description,service_area,price_amount,price_type,delivery_mode,status,is_active,created_at").eq("provider_id", auth.user.id).order("created_at", { ascending: false }),
      supabase.from("service_requests").select("id,customer_id,service_id,message,preferred_date,status,created_at,provider_services(service_name)").eq("provider_id",auth.user.id).order("created_at",{ascending:false}),
    ]);
    if (profile?.account_type !== "provider") { window.location.assign("/"); return; }
    if (rowsError) setError(rowsError.message);
    if (requestError) setError(requestError.message);
    setRequests((requestRows??[]) as unknown as RequestRow[]);
    setApplication(app as Application | null);
    setServices((rows ?? []) as Service[]);
    setLoading(false);
  }, [supabase]);

  useEffect(() => { void refresh(); }, [refresh]);
  useEffect(()=>{if(!supabase||!selectedRequest){setRequestMessages([]);return;}let active=true;supabase.from("request_messages").select("id,request_id,sender_id,body,created_at").eq("request_id",selectedRequest).order("created_at").then(({data,error:e})=>{if(!active)return;if(e)setError(e.message);else setRequestMessages(data??[]);});return()=>{active=false;};},[supabase,selectedRequest,notice]);

  function editService(row: Service) {
    setEditingId(row.id);
    setForm({ service_name: row.service_name, category: row.category, description: row.description, service_area: row.service_area, price_amount: row.price_amount === null ? "" : String(row.price_amount), price_type: row.price_type, delivery_mode: row.delivery_mode });
    setNotice(""); setError("");
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  async function saveService(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!supabase || !userId) return;
    setSaving(true); setError(""); setNotice("");
    const payload = {
      service_name: form.service_name.trim(), category: form.category,
      description: form.description.trim(), service_area: form.service_area.trim(),
      price_amount: form.price_amount.trim() ? Number(form.price_amount) : null,
      price_type: form.price_type, delivery_mode: form.delivery_mode, updated_at: new Date().toISOString(),
    };
    const result = editingId
      ? await supabase.from("provider_services").update(payload).eq("id", editingId).eq("provider_id", userId)
      : await supabase.from("provider_services").insert({ ...payload, provider_id: userId, status: "pending", is_active: true });
    if (result.error) setError(result.error.message);
    else {
      setNotice(editingId ? "Serviço atualizado. O status de aprovação foi preservado." : "Serviço enviado para análise. Você pode cadastrar outros serviços.");
      setForm(emptyForm); setEditingId(""); await refresh();
    }
    setSaving(false);
  }

  async function toggleActive(row: Service) {
    if (!supabase) return;
    const { error: updateError } = await supabase.from("provider_services").update({ is_active: !row.is_active, updated_at: new Date().toISOString() }).eq("id", row.id).eq("provider_id", userId);
    if (updateError) setError(updateError.message); else { setNotice(row.is_active ? "Serviço desativado." : "Serviço ativado."); await refresh(); }
  }

  async function deleteService(row: Service) {
    if (!supabase || !window.confirm("Excluir este serviço permanentemente?")) return;
    const { error: deleteError } = await supabase.from("provider_services").delete().eq("id", row.id).eq("provider_id", userId);
    if (deleteError) setError(deleteError.message); else { setNotice("Serviço excluído."); await refresh(); }
  }

  async function updateRequest(row:RequestRow,status:"accepted"|"declined"|"in_progress"|"completed"){if(!supabase)return;const {error:e}=await supabase.from("service_requests").update({status}).eq("id",row.id).eq("provider_id",userId);if(e)setError(e.message);else{setNotice("Status atualizado.");await refresh();}}
  async function sendReply(event:FormEvent<HTMLFormElement>){event.preventDefault();if(!supabase||!selectedRequest||!reply.trim())return;const {error:e}=await supabase.from("request_messages").insert({request_id:selectedRequest,sender_id:userId,body:reply.trim()});if(e)setError(e.message);else{setReply("");setNotice("Resposta enviada.");}}
  async function logout() { if (supabase) { await supabase.auth.signOut(); window.location.assign("/"); } }

  if (loading) return <main className="pro-dashboard"><p>Carregando seu painel profissional...</p></main>;

  return <main className="pro-dashboard">
    <header className="pro-topbar"><Link href="/" className="pro-brand">← MaisuApp</Link><div><span>{email}</span><button onClick={logout}>Sair da conta</button></div></header>
    <section className="pro-content">
      <div className="pro-heading"><div><span className="pro-eyebrow">MAISUAPP · ÁREA DO PROFISSIONAL</span><h1>Painel do profissional</h1><p>Gerencie seu perfil e publique vários serviços em um único cadastro.</p></div><span className={"pro-status pro-" + (application?.status ?? "pending")}>{application?.status === "approved" ? "Perfil aprovado" : application?.status === "rejected" ? "Perfil rejeitado" : application?.status === "suspended" ? "Perfil suspenso" : "Perfil em análise"}</span></div>
      <section className="pro-profile-card"><div><span className="pro-eyebrow">PERFIL DA EMPRESA / PROFISSIONAL</span><h2>{application?.business_name ?? "Seu perfil profissional"}</h2><p>{application?.category ?? "Categoria a definir"} · {application?.city ?? "Cidade a definir"}</p></div><p className="pro-profile-note">A aprovação do perfil profissional é feita pela equipe MaisuApp. Cada serviço também passa por análise antes de aparecer publicamente.</p></section>
      {error && <div className="pro-alert pro-error" role="alert">{error}</div>}
      {notice && <div className="pro-alert pro-success" role="status">{notice}</div>}
      <section className="pro-form-card">
        <div className="pro-section-title"><div><span className="pro-eyebrow">{editingId ? "EDITAR ANÚNCIO" : "NOVO ANÚNCIO"}</span><h2>{editingId ? "Editar serviço" : "Cadastrar um serviço"}</h2><p>Cadastre cada tipo de serviço separadamente. Não há limite de quantidade nesta etapa.</p></div></div>
        <form className="pro-service-form" onSubmit={saveService}>
          <label>Nome do serviço *<input required minLength={3} maxLength={140} value={form.service_name} onChange={e => setForm({ ...form, service_name: e.target.value })} placeholder="Ex.: Limpeza residencial"/></label>
          <label>Categoria *<select value={form.category} onChange={e => setForm({ ...form, category: e.target.value })}>{["Casa & reformas","Automotivo","Idiomas & apoio","Tecnologia","Aulas & cursos","Limpeza","Beleza & bem-estar","Transporte","Alimentação","Outros serviços"].map(x => <option key={x}>{x}</option>)}</select></label>
          <label className="pro-wide">Descrição do serviço *<textarea required minLength={20} maxLength={2500} rows={4} value={form.description} onChange={e => setForm({ ...form, description: e.target.value })} placeholder="Explique o que está incluído, experiência, condições e diferenciais (mínimo 20 caracteres)."/></label>
          <label>Área de atendimento *<input required minLength={2} maxLength={160} value={form.service_area} onChange={e => setForm({ ...form, service_area: e.target.value })} placeholder="Izumo, Matsue, Shimane"/></label>
          <label>Valor (¥) — opcional<input type="number" min="0" step="1" value={form.price_amount} onChange={e => setForm({ ...form, price_amount: e.target.value })} placeholder="Deixe vazio para orçamento"/></label>
          <label>Tipo de preço<select value={form.price_type} onChange={e => setForm({ ...form, price_type: e.target.value as Service["price_type"] })}><option value="quote">Sob consulta</option><option value="fixed">Preço fixo</option><option value="hourly">Por hora</option><option value="starting_at">A partir de</option></select></label>
          <label>Forma de atendimento<select value={form.delivery_mode} onChange={e => setForm({ ...form, delivery_mode: e.target.value as Service["delivery_mode"] })}><option value="onsite">Presencial</option><option value="remote">Online / remoto</option><option value="both">Presencial e online</option></select></label>
          <div className="pro-form-actions"><button className="pro-primary" type="submit" disabled={saving}>{saving ? "Salvando..." : editingId ? "Salvar alterações" : "Enviar serviço para análise"}</button>{editingId && <button className="pro-secondary" type="button" onClick={() => { setEditingId(""); setForm(emptyForm); }}>Cancelar edição</button>}</div>
        </form>
      </section>
      <section className="pro-list-section"><div className="pro-section-title"><div><span className="pro-eyebrow">SOLICITAÇÕES DE CLIENTES</span><h2>Atendimentos recebidos <span className="pro-count">{requests.length}</span></h2><p>Responda e atualize o andamento de cada solicitação.</p></div></div>
      {!requests.length?<div className="pro-empty"><h3>Nenhuma solicitação recebida</h3><p>As solicitações de clientes aparecerão aqui.</p></div>:<div className="pro-service-list">{requests.map(row=><article className="pro-service-card" key={row.id}><div className="pro-service-card-head"><div><h3>{row.provider_services?.service_name??"Serviço"}</h3><p>Cliente · {row.customer_id.slice(0,8)}…</p></div><span className={"pro-status pro-"+row.status}>{row.status}</span></div><p>{row.message}</p>{row.preferred_date&&<small>Data desejada: {row.preferred_date}</small>}<div className="pro-service-actions"><button onClick={()=>setSelectedRequest(row.id)}>Abrir conversa</button>{row.status==="new"&&<><button onClick={()=>void updateRequest(row,"accepted")}>Aceitar</button><button className="pro-danger" onClick={()=>void updateRequest(row,"declined")}>Recusar</button></>}{row.status==="accepted"&&<button onClick={()=>void updateRequest(row,"in_progress")}>Iniciar</button>}{row.status==="in_progress"&&<button onClick={()=>void updateRequest(row,"completed")}>Concluir</button>}</div></article>)}</div>}</section>
      {selectedRequest&&<section className="pro-form-card"><h2>Conversa com o cliente</h2><div className="pro-message-list">{requestMessages.map(m=><div className={m.sender_id===userId?"pro-message own":"pro-message"} key={m.id}><p>{m.body}</p><small>{m.sender_id===userId?"Você":"Cliente"} · {new Date(m.created_at).toLocaleString("ja-JP")}</small></div>)}</div><form className="pro-message-form" onSubmit={sendReply}><textarea required maxLength={3000} rows={2} value={reply} onChange={e=>setReply(e.target.value)} placeholder="Responder ao cliente..."/><button className="pro-primary">Enviar mensagem</button></form></section>}
      <section className="pro-list-section"><div className="pro-section-title"><div><span className="pro-eyebrow">MEU CATÁLOGO</span><h2>Meus serviços <span className="pro-count">{services.length}</span></h2><p>Você pode cadastrar, editar, pausar e remover seus anúncios.</p></div></div>
        {services.length === 0 ? <div className="pro-empty"><span>＋</span><h3>Seu catálogo ainda está vazio</h3><p>Cadastre seu primeiro serviço no formulário acima. Depois você poderá adicionar quantos serviços precisar.</p></div> : <div className="pro-service-list">{services.map(row => <article className="pro-service-card" key={row.id}><div className="pro-service-card-head"><div><h3>{row.service_name}</h3><p>{row.category} · {row.service_area}</p></div><span className={"pro-status pro-" + row.status}>{row.status === "approved" ? "Aprovado" : row.status === "rejected" ? "Rejeitado" : row.status === "suspended" ? "Suspenso" : "Aguardando análise"}</span></div><p className="pro-service-description">{row.description}</p><div className="pro-service-meta"><span>{row.price_amount === null ? "Preço sob consulta" : "¥" + Number(row.price_amount).toLocaleString("ja-JP")}</span><span>{row.delivery_mode === "onsite" ? "Presencial" : row.delivery_mode === "remote" ? "Online" : "Presencial e online"}</span><span>{row.is_active ? "Ativo" : "Pausado"}</span></div><div className="pro-service-actions"><button onClick={() => editService(row)}>Editar</button><button onClick={() => void toggleActive(row)}>{row.is_active ? "Pausar anúncio" : "Ativar anúncio"}</button><button className="pro-danger" onClick={() => void deleteService(row)}>Excluir</button></div></article>)}</div>}
      </section>
    </section>
  </main>;
}
