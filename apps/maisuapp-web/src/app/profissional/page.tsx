"use client";

import { useCallback, useEffect, useMemo, useState, type FormEvent } from "react";
import { createClient } from "@/lib/supabase/client";
import type { User } from "@supabase/supabase-js";

type Service = {
  id: string;
  provider_id: string;
  service_name: string;
  category: string;
  description: string;
  service_area: string;
  price_amount: number | null;
  price_type: "fixed" | "hourly" | "starting_at" | "quote";
  delivery_mode: "onsite" | "remote" | "both";
  status: "pending" | "approved" | "rejected" | "suspended";
  is_active: boolean;
  created_at: string;
  updated_at: string;
};

const categories = [
  "Casa & reformas", "Limpeza", "Mudanças", "Automotivo", "Idiomas & tradução",
  "Aulas & cursos", "Tecnologia", "Beleza & bem-estar", "Cuidados", "Jardinagem",
  "Transporte", "Outros serviços",
];

const labels = {
  pt: {
    eyebrow: "PAINEL DO PROFISSIONAL", title: "Meus serviços", intro: "Cadastre e gerencie todos os serviços que você oferece no MaisuApp.",
    add: "Adicionar serviço", edit: "Editar serviço", new: "Novo serviço", name: "Nome do serviço", category: "Categoria",
    description: "Descrição do serviço", area: "Área de atendimento", price: "Preço (¥)", priceType: "Modelo de preço",
    fixed: "Preço fixo", hourly: "Por hora", starting_at: "A partir de", quote: "Sob consulta",
    mode: "Como o serviço é realizado", onsite: "Presencial", remote: "Online / remoto", both: "Presencial e remoto",
    save: "Salvar serviço", cancel: "Cancelar", empty: "Você ainda não cadastrou serviços.",
    emptySub: "Adicione seu primeiro serviço. Você poderá cadastrar quantos serviços diferentes precisar.",
    count: "serviços cadastrados", pending: "Em análise", approved: "Aprovado", rejected: "Rejeitado", suspended: "Suspenso",
    active: "Ativo", inactive: "Pausado", activate: "Ativar", pause: "Pausar", remove: "Excluir", confirmDelete: "Deseja excluir este serviço?",
    saveOk: "Serviço salvo. Ele ficará em análise antes de aparecer no catálogo público.", updateOk: "Alterações salvas. O serviço voltou para análise.",
    error: "Não foi possível concluir. Tente novamente.", loading: "Carregando sua área profissional…",
    approval: "Seu perfil profissional ainda não foi aprovado. Você poderá cadastrar serviços assim que a análise for concluída.",
    back: "Voltar ao MaisuApp", required: "Preencha todos os campos obrigatórios. A descrição deve ter pelo menos 20 caracteres.",
    noPrice: "Deixar em branco se o preço for sob consulta", serviceAreaHint: "Ex.: Izumo, Matsue e região",
    service: "serviço", services: "serviços", logout: "Sair da conta", statusHint: "Cada serviço é analisado individualmente. Alterações em um serviço aprovado exigem nova análise."
  },
  ja: {
    eyebrow: "事業者ダッシュボード", title: "登録サービス", intro: "MaisuAppで提供するサービスを登録・管理できます。",
    add: "サービスを追加", edit: "サービスを編集", new: "新しいサービス", name: "サービス名", category: "カテゴリー",
    description: "サービス内容", area: "対応エリア", price: "料金（¥）", priceType: "料金体系",
    fixed: "固定料金", hourly: "時間単位", starting_at: "〜から", quote: "要相談",
    mode: "提供方法", onsite: "対面", remote: "オンライン", both: "対面・オンライン",
    save: "保存する", cancel: "キャンセル", empty: "サービスはまだ登録されていません。",
    emptySub: "最初のサービスを追加しましょう。複数のサービスを登録できます。",
    count: "登録済みサービス", pending: "審査中", approved: "承認済み", rejected: "却下", suspended: "停止中",
    active: "公開中", inactive: "停止中", activate: "公開する", pause: "停止する", remove: "削除", confirmDelete: "このサービスを削除しますか？",
    saveOk: "サービスを保存しました。公開前に審査されます。", updateOk: "変更を保存しました。再審査が必要です。",
    error: "保存できませんでした。もう一度お試しください。", loading: "事業者ページを読み込み中…",
    approval: "事業者プロフィールの承認後にサービスを登録できます。",
    back: "MaisuAppに戻る", required: "必須項目を入力してください。サービス内容は20文字以上必要です。",
    noPrice: "要相談の場合は空欄にしてください", serviceAreaHint: "例：出雲市、松江市とその周辺",
    service: "件", services: "件", logout: "ログアウト", statusHint: "サービスごとに審査します。承認済みサービスを編集すると再審査になります。"
  }
} as const;

const blankForm = {
  service_name: "", category: categories[0], description: "", service_area: "Izumo",
  price_amount: "", price_type: "quote" as Service["price_type"], delivery_mode: "onsite" as Service["delivery_mode"],
};

export default function ProviderDashboard() {
  const [language, setLanguage] = useState<"pt" | "ja">("pt");
  const [user, setUser] = useState<User | null>(null);
  const [applicationStatus, setApplicationStatus] = useState<string | null>(null);
  const [businessName, setBusinessName] = useState("");
  const [services, setServices] = useState<Service[]>([]);
  const [form, setForm] = useState(blankForm);
  const [editingId, setEditingId] = useState<string | null>(null);
  const [formOpen, setFormOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const supabase = useMemo(() => createClient(), []);
  const t = labels[language];

  const load = useCallback(async (userId: string) => {
    if (!supabase) return;
    const [{ data: profile }, { data: application }, { data: rows, error: serviceError }] = await Promise.all([
      supabase.from("profiles").select("full_name,account_type").eq("id", userId).maybeSingle(),
      supabase.from("provider_applications").select("business_name,status").eq("user_id", userId).maybeSingle(),
      supabase.from("provider_services").select("*").eq("provider_id", userId).order("created_at", { ascending: false }),
    ]);
    if (serviceError) throw serviceError;
    setBusinessName(application?.business_name || profile?.full_name || "");
    setApplicationStatus(application?.status || null);
    setServices((rows || []) as Service[]);
  }, [supabase]);

  useEffect(() => {
    if (!supabase) { setError("Configuração de autenticação indisponível."); setLoading(false); return; }
    let active = true;
    supabase.auth.getUser().then(async ({ data, error: authError }) => {
      if (!active) return;
      if (authError || !data.user) { window.location.assign("/?provider_login=1"); return; }
      setUser(data.user);
      try { await load(data.user.id); }
      catch (e) { if (active) setError(e instanceof Error ? e.message : "Falha ao carregar serviços."); }
      finally { if (active) setLoading(false); }
    });
    return () => { active = false; };
  }, [supabase, load]);

  function startNew() {
    setEditingId(null);
    setForm({ ...blankForm });
    setNotice("");
    setError("");
    setFormOpen(true);
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  function startEdit(service: Service) {
    setEditingId(service.id);
    setForm({
      service_name: service.service_name,
      category: service.category,
      description: service.description,
      service_area: service.service_area,
      price_amount: service.price_amount === null ? "" : String(service.price_amount),
      price_type: service.price_type,
      delivery_mode: service.delivery_mode,
    });
    setNotice("");
    setError("");
    setFormOpen(true);
    window.scrollTo({ top: 0, behavior: "smooth" });
  }

  async function saveService(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setError("");
    setNotice("");
    if (!user || !supabase) return;
    if (form.service_name.trim().length < 2 || form.description.trim().length < 20 || form.service_area.trim().length < 2) {
      setError(t.required);
      return;
    }
    setBusy(true);
    const payload = {
      service_name: form.service_name.trim(),
      category: form.category,
      description: form.description.trim(),
      service_area: form.service_area.trim(),
      price_amount: form.price_amount.trim() === "" ? null : Number(form.price_amount),
      price_type: form.price_type,
      delivery_mode: form.delivery_mode,
    };
    try {
      if (editingId) {
        const { error: updateError } = await supabase.from("provider_services").update(payload).eq("id", editingId).eq("provider_id", user.id);
        if (updateError) throw updateError;
        setNotice(t.updateOk);
      } else {
        const { error: insertError } = await supabase.from("provider_services").insert({ ...payload, provider_id: user.id, status: "pending" });
        if (insertError) throw insertError;
        setNotice(t.saveOk);
      }
      setForm({ ...blankForm });
      setEditingId(null);
      setFormOpen(false);
      await load(user.id);
    } catch (e) {
      setError(e instanceof Error ? e.message : t.error);
    } finally { setBusy(false); }
  }

  async function toggleActive(service: Service) {
    if (!supabase || !user) return;
    setBusy(true); setError(""); setNotice("");
    const { error: updateError } = await supabase.from("provider_services").update({ is_active: !service.is_active }).eq("id", service.id).eq("provider_id", user.id);
    if (updateError) setError(updateError.message);
    else await load(user.id);
    setBusy(false);
  }

  async function deleteService(service: Service) {
    if (!supabase || !user || !window.confirm(t.confirmDelete)) return;
    setBusy(true); setError(""); setNotice("");
    const { error: deleteError } = await supabase.from("provider_services").delete().eq("id", service.id).eq("provider_id", user.id);
    if (deleteError) setError(deleteError.message);
    else await load(user.id);
    setBusy(false);
  }

  async function signOut() {
    if (!supabase) return;
    await supabase.auth.signOut();
    window.location.assign("/");
  }

  const counts = {
    total: services.length,
    pending: services.filter(s => s.status === "pending").length,
    approved: services.filter(s => s.status === "approved").length,
  };

  if (loading) return <main className="provider-loading">{t.loading}</main>;
  if (!user) return <main className="provider-loading">{t.loading}</main>;

  return <main className="provider-dashboard">
    <header className="provider-topbar">
      <a className="provider-brand" href="/"><img src="/brand/maisuapp-icon.png" alt="" /><img src="/brand/maisuapp-wordmark.png" alt="MaisuApp" /></a>
      <div className="provider-top-actions">
        <button type="button" className="provider-language" onClick={() => setLanguage(language === "pt" ? "ja" : "pt")}>{language === "pt" ? "PT" : "日本語"}⌄</button>
        <span>{businessName || user.email}</span>
        <button type="button" className="provider-logout" onClick={signOut}>{t.logout}</button>
      </div>
    </header>
    <section className="provider-content">
      <div className="provider-heading">
        <div><span className="provider-eyebrow">{t.eyebrow}</span><h1>{t.title}</h1><p>{t.intro}</p></div>
        <button className="provider-add-button" type="button" onClick={startNew} disabled={applicationStatus !== "approved"}>＋ {t.add}</button>
      </div>
      <div className="provider-summary">
        <article><span>{t.count}</span><strong>{counts.total}</strong></article>
        <article><span>{t.pending}</span><strong>{counts.pending}</strong></article>
        <article><span>{t.approved}</span><strong>{counts.approved}</strong></article>
      </div>
      {applicationStatus !== "approved" && <div className="provider-alert">{t.approval}</div>}
      {notice && <div className="provider-notice" role="status">{notice}</div>}
      {error && <div className="provider-error" role="alert">{error}</div>}
      <div className="provider-main-grid">
        {formOpen && <section className="provider-form-card">
          <div className="provider-card-heading"><div><span>{t.eyebrow}</span><h2>{editingId ? t.edit : t.new}</h2></div><button type="button" onClick={() => setFormOpen(false)} aria-label={t.cancel}>×</button></div>
          <form onSubmit={saveService} className="provider-service-form">
            <label>{t.name}<input value={form.service_name} onChange={e => setForm(v => ({ ...v, service_name: e.target.value }))} minLength={2} maxLength={140} required placeholder="Ex.: Instalação de ar-condicionado" /></label>
            <label>{t.category}<select value={form.category} onChange={e => setForm(v => ({ ...v, category: e.target.value }))}>{categories.map(c => <option key={c}>{c}</option>)}</select></label>
            <label className="provider-field-wide">{t.description}<textarea value={form.description} onChange={e => setForm(v => ({ ...v, description: e.target.value }))} minLength={20} maxLength={2500} rows={5} required placeholder="Explique o que está incluído, sua experiência e os detalhes importantes." /></label>
            <label>{t.area}<input value={form.service_area} onChange={e => setForm(v => ({ ...v, service_area: e.target.value }))} minLength={2} maxLength={160} required placeholder={t.serviceAreaHint} /></label>
            <label>{t.mode}<select value={form.delivery_mode} onChange={e => setForm(v => ({ ...v, delivery_mode: e.target.value as Service["delivery_mode"] }))}><option value="onsite">{t.onsite}</option><option value="remote">{t.remote}</option><option value="both">{t.both}</option></select></label>
            <label>{t.priceType}<select value={form.price_type} onChange={e => setForm(v => ({ ...v, price_type: e.target.value as Service["price_type"] }))}><option value="quote">{t.quote}</option><option value="fixed">{t.fixed}</option><option value="hourly">{t.hourly}</option><option value="starting_at">{t.starting_at}</option></select></label>
            <label>{t.price}<input type="number" min="0" step="1" value={form.price_amount} onChange={e => setForm(v => ({ ...v, price_amount: e.target.value }))} placeholder="Ex.: 5000" /><small>{t.noPrice}</small></label>
            <div className="provider-form-actions"><button type="button" className="provider-secondary" onClick={() => setFormOpen(false)}>{t.cancel}</button><button type="submit" className="provider-add-button" disabled={busy}>{busy ? "…" : t.save}</button></div>
          </form>
        </section>}
        <section className="provider-list-section">
          <div className="provider-list-heading"><div><span>{t.eyebrow}</span><h2>{t.title}</h2></div><small>{t.statusHint}</small></div>
          {services.length === 0 ? <div className="provider-empty"><div>✦</div><h3>{t.empty}</h3><p>{t.emptySub}</p><button type="button" className="provider-add-button" onClick={startNew} disabled={applicationStatus !== "approved"}>＋ {t.add}</button></div> :
            <div className="provider-service-list">{services.map(service => <article className="provider-service-card" key={service.id}>
              <div className="provider-service-top"><div><span className="provider-service-category">{service.category}</span><h3>{service.service_name}</h3><p>{service.service_area} · {service.delivery_mode === "remote" ? t.remote : service.delivery_mode === "both" ? t.both : t.onsite}</p></div>
                <div className="provider-service-badges"><span className={"provider-status status-" + service.status}>{t[service.status]}</span><span className={"provider-active " + (service.is_active ? "is-active" : "is-inactive")}>{service.is_active ? t.active : t.inactive}</span></div>
              </div>
              <p className="provider-service-description">{service.description}</p>
              <div className="provider-service-bottom"><span>{service.price_amount === null ? t.quote : "¥" + Number(service.price_amount).toLocaleString("ja-JP") + (service.price_type === "hourly" ? " / h" : service.price_type === "starting_at" ? "+" : "")}</span>
                <div><button type="button" onClick={() => startEdit(service)} disabled={busy}>{t.edit}</button><button type="button" onClick={() => void toggleActive(service)} disabled={busy}>{service.is_active ? t.pause : t.activate}</button><button type="button" className="provider-delete" onClick={() => void deleteService(service)} disabled={busy}>{t.remove}</button></div>
              </div>
            </article>)}</div>}
        </section>
      </div>
      <p className="provider-footnote">{t.statusHint}</p>
      <a className="provider-back-link" href="/">{t.back}</a>
    </section>
  </main>;
}
