"use client";

import Link from "next/link";
import { FormEvent, useEffect, useMemo, useState } from "react";
import { createClient } from "@/lib/supabase/client";
import type { User } from "@supabase/supabase-js";

const prefectures = [
  { code: "all", pt: "Toda Chūgoku", ja: "中国地方全域" },
  { code: "31", pt: "Tottori", ja: "鳥取県" },
  { code: "32", pt: "Shimane", ja: "島根県" },
  { code: "33", pt: "Okayama", ja: "岡山県" },
  { code: "34", pt: "Hiroshima", ja: "広島県" },
  { code: "35", pt: "Yamaguchi", ja: "山口県" },
];

const copy = {
  pt: {
    explore: "Explorar serviços", how: "Como funciona", professional: "Sou profissional", login: "Entrar", offer: "Oferecer serviços",
    eyebrow: "CONECTANDO PESSOAS E SERVIÇOS NO JAPÃO", headlineA: "O profissional certo.", headlineB: "Mais perto de você.",
    intro: "Descubra serviços locais, compare opções e encontre quem pode ajudar — em toda a região de Chūgoku.",
    searchPlaceholder: "Qual serviço você está procurando?", prefecture: "Selecionar província", search: "Buscar serviços",
    provinces: "províncias", onePlace: "lugar para encontrar soluções", audience: "Para residentes japoneses e estrangeiros",
    trustIntro: "UMA NOVA FORMA DE ENCONTRAR AJUDA", near: "Perto de você", nearSub: "Serviços da sua região", clear: "Mais transparência", clearSub: "Informações claras", options: "Mais possibilidades", optionsSub: "Conexões que facilitam",
    categoryEyebrow: "EXPLORE POR CATEGORIA", categoryTitle: "O que você precisa resolver?", categorySub: "Encontre a categoria certa e comece por aí.", allCategories: "Ver todas as categorias",
    resultsEyebrow: "DESCOBERTA LOCAL", servicesIn: "Serviços em", catalog: "Catálogo em preparação", catalogSub: "Estamos preparando o catálogo regional com informações empresariais e perfis autorizados.",
    emptyTitle: "Sua próxima solução começa aqui.", emptySub: "Os perfis serão exibidos após a verificação das informações e das permissões de publicação. Nenhuma empresa é apresentada como verificada sem confirmação.",
    register: "Quero cadastrar meu serviço", simple: "SIMPLES ASSIM", howTitle: "Uma conexão. Novas possibilidades.", find: "Encontre", findSub: "Busque por serviço, categoria ou região.", know: "Conheça", knowSub: "Confira informações e detalhes do profissional.", connect: "Conecte-se", connectSub: "Entre em contato e combine diretamente.",
    providerEyebrow: "VOCÊ OFERECE SERVIÇOS?", providerTitle: "Seu trabalho merece ser encontrado.", providerSub: "Apresente seu negócio a novos clientes em toda a região de Chūgoku.", registerInterest: "Tenho interesse em cadastrar",
    footer: "Conectando pessoas e serviços no Japão.", contact: "Contato", formTitle: "Cadastro de interesse profissional", formSub: "Preencha os dados abaixo. Seu aplicativo de e-mail será aberto com a solicitação pronta para envio.", name: "Nome completo", email: "E-mail", service: "Serviço oferecido", area: "Região de atendimento", message: "Apresente brevemente seu serviço (opcional)", send: "Preparar solicitação por e-mail", close: "Fechar", required: "Preencha nome, e-mail e serviço oferecido.", mailNote: "Este formulário prepara um e-mail; ainda não grava o cadastro em um banco de dados."
  },
  ja: {
    explore: "サービスを探す", how: "利用方法", professional: "事業者の方へ", login: "ログイン", offer: "サービスを掲載する",
    eyebrow: "日本で人とサービスをつなぐ", headlineA: "あなたにぴったりのプロを。", headlineB: "もっと身近に。",
    intro: "中国地方の地域サービスを探して、比較して、あなたをサポートする人を見つけましょう。",
    searchPlaceholder: "お探しのサービスは何ですか？", prefecture: "都道府県を選択", search: "サービスを検索",
    provinces: "県", onePlace: "つの場所で解決策を探す", audience: "日本人と外国人住民の皆さまへ",
    trustIntro: "新しいサービスの探し方", near: "身近なサービス", nearSub: "地域の専門家とつながる", clear: "わかりやすい情報", clearSub: "透明性のある情報", options: "広がる可能性", optionsSub: "新しいつながりを",
    categoryEyebrow: "カテゴリーから探す", categoryTitle: "どんなお困りごとですか？", categorySub: "カテゴリーを選んで、サービスを探しましょう。", allCategories: "すべてのカテゴリーを見る",
    resultsEyebrow: "地域のサービス", servicesIn: "サービスエリア：", catalog: "掲載準備中", catalogSub: "地域の事業者情報と掲載許可を確認しながら、サービス一覧を準備しています。",
    emptyTitle: "次の解決策を、ここから。", emptySub: "掲載情報と公開許可の確認後にプロフィールを表示します。確認されていない事業者を、認証済みとして表示することはありません。",
    register: "サービスの掲載を申し込む", simple: "かんたん3ステップ", howTitle: "つながることで、新しい可能性が生まれる。", find: "探す", findSub: "サービス、カテゴリー、地域から検索。", know: "知る", knowSub: "事業者の情報やサービス内容を確認。", connect: "つながる", connectSub: "事業者に連絡して、直接相談。",
    providerEyebrow: "サービスを提供していますか？", providerTitle: "あなたの仕事を、必要な人へ。", providerSub: "中国地方の新しいお客様に、あなたのサービスを紹介しましょう。", registerInterest: "掲載に興味があります",
    footer: "日本で人とサービスをつなぐ。", contact: "お問い合わせ", formTitle: "事業者登録のお問い合わせ", formSub: "以下をご入力ください。メールアプリが開き、送信用の内容が作成されます。", name: "氏名", email: "メールアドレス", service: "提供するサービス", area: "対応地域", message: "サービスの概要（任意）", send: "メールで申し込む", close: "閉じる", required: "氏名、メールアドレス、サービス内容を入力してください。", mailNote: "このフォームはメールを作成します。データベースへの登録機能はまだ接続されていません。"
  }
} as const;

const categories = [
  { icon: "🏠", pt: "Casa & reformas", ja: "住まい・リフォーム", subPt: "Manutenção, limpeza e mudanças", subJa: "修理、清掃、引っ越し" },
  { icon: "🚗", pt: "Automotivo", ja: "自動車", subPt: "Mecânica, pneus e shaken", subJa: "整備、タイヤ、車検" },
  { icon: "🗣️", pt: "Idiomas & apoio", ja: "言語・生活サポート", subPt: "Tradução e interpretação", subJa: "翻訳・通訳" },
  { icon: "💻", pt: "Tecnologia", ja: "テクノロジー", subPt: "Computadores e suporte digital", subJa: "パソコン・デジタルサポート" },
  { icon: "📚", pt: "Aulas & cursos", ja: "レッスン・講座", subPt: "Aprendizado e desenvolvimento", subJa: "学習・スキルアップ" },
  { icon: "✨", pt: "Outros serviços", ja: "その他のサービス", subPt: "Profissionais da sua região", subJa: "地域の専門家" },
];

export default function Home() {
  const [region, setRegion] = useState("all");
  const [query, setQuery] = useState("");
  const [language, setLanguage] = useState<"pt" | "ja">("pt");
  const [showRegistration, setShowRegistration] = useState(false);
  const [authMode, setAuthMode] = useState<"signup" | "login">("signup");
  const [accountType, setAccountType] = useState<"customer" | "provider">("customer");
  const [campaignCode, setCampaignCode] = useState("");
  const [password, setPassword] = useState("");
  const [phone, setPhone] = useState("");
  const [businessName, setBusinessName] = useState("");
  const [category, setCategory] = useState("Casa & reformas");
  const [city, setCity] = useState("Izumo");
  const [description, setDescription] = useState("");
  const [authBusy, setAuthBusy] = useState(false);
  const [authNotice, setAuthNotice] = useState("");
  const [registrationSent, setRegistrationSent] = useState(false);
  const [authError, setAuthError] = useState("");
  const [resetBusy,setResetBusy]=useState(false);
  const [resetNotice,setResetNotice]=useState("");
  const [currentUser, setCurrentUser] = useState<User | null>(null);
  const [providerStatus, setProviderStatus] = useState<string | null>(null);
  const [profileName, setProfileName] = useState("");
  const [profileAccountType, setProfileAccountType] = useState<"customer" | "provider" | null>(null);
  const [catalogServices, setCatalogServices] = useState<Array<{id:string;provider_id:string;service_name:string;category:string;description:string;service_area:string;price_amount:number|null;price_type:string;delivery_mode:string;provider_name:string;provider_city:string}>>([]);
  const [catalogLoading, setCatalogLoading] = useState(true);
  const [catalogError, setCatalogError] = useState("");
  const supabase = useMemo(() => createClient(), []);

  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const t = copy[language];
  useEffect(() => {
    const timer = window.setTimeout(() => {
    const ref = new URLSearchParams(window.location.search).get("ref");
    if (ref === "partner_shimane_2027") {
      setCampaignCode(ref);
      setAccountType("customer");
    }
    if (new URLSearchParams(window.location.search).get("signup") === "1") { setAuthMode("signup"); setAccountType("customer"); setShowRegistration(true); }
    if (new URLSearchParams(window.location.search).get("admin_login") === "1") {
      setAuthMode("login");
      setShowRegistration(true);
    }
    }, 0);
    return () => window.clearTimeout(timer);
  }, []);

  useEffect(() => {
    if (!supabase) return;
    let active = true;
    supabase.auth.getUser().then(async ({ data }) => {
      if (!active) return;
      setCurrentUser(data.user);
      if (data.user) await loadAccount(data.user.id);
    });
    const { data: listener } = supabase.auth.onAuthStateChange((_event, session) => {
      if (!active) return;
      setCurrentUser(session?.user ?? null);
      if (session?.user) void loadAccount(session.user.id);
      else { setProviderStatus(null); setProfileName(""); setProfileAccountType(null); }
    });
    return () => { active = false; listener.subscription.unsubscribe(); };
  }, [supabase]);

  async function loadAccount(userId: string) {
    if (!supabase) return;
    const [{ data: profile }, { data: application }] = await Promise.all([
      supabase.from("profiles").select("full_name,account_type").eq("id", userId).maybeSingle(),
      supabase.from("provider_applications").select("status").eq("user_id", userId).maybeSingle(),
    ]);
    setProfileName(profile?.full_name ?? "");
    setProfileAccountType(profile?.account_type === "provider" ? "provider" : "customer");
    setProviderStatus(application?.status ?? null);
  }

  async function submitAccount(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setAuthError("");
    setAuthNotice("");
    if (!supabase) { setAuthError("Serviço de autenticação indisponível."); return; }
    setAuthBusy(true);
    try {
      if (authMode === "login") {
        const { data, error } = await supabase.auth.signInWithPassword({ email: email.trim(), password });
        if (error) throw error;
        if (data.user?.app_metadata?.role === "admin") {
          window.location.assign("/admin");
          return;
        }
        const {data: account}=await supabase.from("profiles").select("account_type").eq("id",data.user.id).maybeSingle();
        const next=new URLSearchParams(window.location.search).get("next");
        if(next && next.startsWith("/") && !next.startsWith("//")){window.location.assign(next);return;}
        window.location.assign(account?.account_type==="provider"?"/professional":"/customer");
      } else {
        const redirectNext = new URLSearchParams(window.location.search).get("next");
        const emailRedirectTo = window.location.origin + "/auth/callback" + (redirectNext && redirectNext.startsWith("/") && !redirectNext.startsWith("//") ? "?next=" + encodeURIComponent(redirectNext) : "");
        const metadata = {
          full_name: name.trim(), phone: phone.trim(), account_type: accountType,
          preferred_language: language, acquisition_source: campaignCode ? "partner" : "direct", campaign_code: campaignCode || null,
          business_name: businessName.trim() || name.trim(),
          category, city: city.trim(), description: description.trim() || "Descrição será adicionada posteriormente.",
        };
        const { data, error } = await supabase.auth.signUp({
          email: email.trim(), password,
          options: { data: metadata, emailRedirectTo },
        });
        if (error) throw error;
        if (data.session && data.user) {
          await loadAccount(data.user.id);
          const next = new URLSearchParams(window.location.search).get("next");
          if (next && next.startsWith("/") && !next.startsWith("//")) { window.location.assign(next); return; }
          setAuthNotice(language === "ja" ? "登録完了。事業者プロフィールは審査待ちです。" : "Cadastro criado. Perfil profissional aguardando análise.");
        } else {
          setRegistrationSent(true);
          setName(""); setPhone(""); setBusinessName(""); setDescription(""); setPassword(""); setEmail("");
        }
      }
    } catch (error) {
      setAuthError(error instanceof Error ? error.message : "Não foi possível concluir a operação.");
    } finally { setAuthBusy(false); }
  }

  async function signOut() {
    if (!supabase) return;
    await supabase.auth.signOut();
    setCurrentUser(null);
    setProviderStatus(null);
    setAuthNotice(language === "ja" ? "ログアウトしました。" : "Você saiu da sua conta.");
  }

  const selectedRegion = useMemo(() => {
    const p = prefectures.find((item) => item.code === region);
    return p ? p[language] : prefectures[0][language];
  }, [region, language]);


  useEffect(() => {
    if (!supabase) { setCatalogLoading(false); setCatalogError("Catálogo indisponível."); return; }
    let active = true;
    supabase.from("marketplace_services").select("id,provider_id,service_name,category,description,service_area,price_amount,price_type,delivery_mode,provider_name,provider_city").order("created_at",{ascending:false}).then(({data,error}) => {
      if (!active) return;
      if (error) setCatalogError("Não foi possível carregar os serviços publicados."); else setCatalogServices(data ?? []);
      setCatalogLoading(false);
    });
    return () => { active = false; };
  }, [supabase]);
  const visibleServices = catalogServices.filter(service => {
    const searchable = [service.service_name,service.category,service.description,service.service_area,service.provider_name].join(" ").toLowerCase();
    const matchesQuery = !query.trim() || searchable.includes(query.trim().toLowerCase());
    const regionText = prefectures.find(p => p.code === region)?.pt ?? "";
    return matchesQuery && (region === "all" || [service.service_area,service.provider_city].join(" ").toLowerCase().includes(regionText.toLowerCase()));
  });

  return <main>
    <header className="topbar">
      <Link className="brand" href="/" aria-label="MaisuApp"><img className="brand-symbol" src="/brand/maisuapp-icon.png" alt="" /><img className="brand-wordmark" src="/brand/maisuapp-wordmark.png" alt="MaisuApp" /></Link>
      <nav className="nav-links" aria-label="Navegação principal"><a href="#categorias">{t.explore}</a><a href="#como-funciona">{t.how}</a><a href="#profissionais">{t.professional}</a><Link href="/one-tap" className="button button-dark button-small">OneTap AI</Link></nav>
      <div className="top-actions"><button className="language" type="button" onClick={() => setLanguage(language === "pt" ? "ja" : "pt")} aria-label="Alternar idioma">{language === "pt" ? "PT" : "日本語"} <span>⌄</span></button><button className="login-link" type="button" onClick={() => { if (currentUser?.app_metadata?.role === "admin") { window.location.assign("/admin"); return; } if (currentUser && profileAccountType === "provider") { window.location.assign("/professional"); return; } if (currentUser && profileAccountType === "customer") { window.location.assign("/customer"); return; } setAuthMode("login"); setShowRegistration(true); }}>{currentUser?.app_metadata?.role === "admin" ? (language === "ja" ? "管理パネル" : "Painel Admin") : currentUser && profileAccountType === "provider" ? (language === "ja" ? "事業者パネル" : "Painel profissional") : currentUser ? (language === "ja" ? "マイページ" : "Minha conta") : t.login}</button><button className="button button-dark button-small" type="button" onClick={() => { setAuthMode("signup"); setAccountType("provider"); setShowRegistration(true); }}>{t.offer} <span>↗</span></button></div>
    </header>
    <section className="hero"><div className="hero-orb orb-one" /><div className="hero-orb orb-two" /><div className="hero-inner">
      <div className="eyebrow"><span className="eyebrow-dot" /> {t.eyebrow}</div>
      <h1>{t.headlineA}<br /><em>{t.headlineB}</em></h1>
      <p className="hero-copy">{t.intro}</p>{campaignCode === "partner_shimane_2027" && <div className="partner-invite-banner" role="status"><b>{language === "ja" ? "提携企業の従業員向けご案内" : "Convite especial para funcionários de empresa parceira"}</b><span>{language === "ja" ? "登録は無料・任意です。ご自身でアカウントを作成してください。" : "Seu cadastro é gratuito e voluntário. Crie sua própria conta para participar."}</span><button type="button" onClick={() => { setAuthMode("signup"); setAccountType("customer"); setShowRegistration(true); }}>{language === "ja" ? "無料で登録する" : "Criar minha conta"}</button></div>}
      <div className="search-panel"><div className="search-input-wrap"><span className="search-icon">⌕</span><input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t.searchPlaceholder} aria-label={t.searchPlaceholder} /></div><div className="search-divider" /><label className="region-select"><span className="pin">⌖</span><select value={region} onChange={(e) => setRegion(e.target.value)} aria-label={t.prefecture}>{prefectures.map((p) => <option key={p.code} value={p.code}>{p[language]}</option>)}</select></label><a className="button button-accent search-button" href="#resultados">{t.search} <span>→</span></a></div>
      <div className="hero-meta"><span><b>5</b> {t.provinces}</span><i /><span><b>1</b> {t.onePlace}</span><span className="hero-note">{t.audience}</span></div>
    </div><div className="hero-stamp"><span>LOCAL</span><b>つながる</b><span>TOGETHER</span></div></section>
    <section className="trust-strip"><div className="trust-inner"><div className="trust-intro">{t.trustIntro}</div><div className="trust-item"><span className="trust-icon">⌖</span><span><b>{t.near}</b><small>{t.nearSub}</small></span></div><div className="trust-item"><span className="trust-icon">◎</span><span><b>{t.clear}</b><small>{t.clearSub}</small></span></div><div className="trust-item"><span className="trust-icon">↗</span><span><b>{t.options}</b><small>{t.optionsSub}</small></span></div></div></section>
    <section className="section categories-section" id="categorias"><div className="section-heading"><div><div className="eyebrow eyebrow-muted">{t.categoryEyebrow}</div><h2>{t.categoryTitle}</h2><p>{t.categorySub}</p></div><a className="text-link" href="#resultados">{t.allCategories} <span>→</span></a></div><div className="category-grid">{categories.map((c, i) => <a className="category-card" href="#resultados" key={c.pt} onClick={() => setQuery(language === "pt" ? c.pt : c.ja)}><span className={"category-icon category-" + i}>{c.icon}</span><span className="category-title">{language === "pt" ? c.pt : c.ja}</span><span className="category-sub">{language === "pt" ? c.subPt : c.subJa}</span><span className="category-arrow">↗</span></a>)}</div></section>
    <section className="results-section" id="resultados"><div className="section results-inner" id="profissionais"><div className="section-heading"><div><div className="eyebrow eyebrow-muted">{t.resultsEyebrow}</div><h2>{t.servicesIn} {selectedRegion}</h2><p>Serviços publicados e aprovados pela equipe MaisuApp.</p></div><span className="coming-pill"><span /> {catalogServices.length} serviços</span></div>{catalogLoading?<div className="empty-state"><h3>Carregando serviços...</h3></div>:catalogError?<div className="empty-state"><h3>Catálogo indisponível</h3><p>{catalogError}</p></div>:visibleServices.length===0?<div className="empty-state"><h3>{catalogServices.length===0?"Estamos preparando os primeiros profissionais.":"Nenhum serviço corresponde à sua busca."}</h3><p>{catalogServices.length===0?"Os serviços aparecerão após a aprovação dos profissionais e anúncios.":"Tente outra palavra-chave ou região."}</p></div>:<div className="marketplace-grid">{visibleServices.map(service=><article className="marketplace-card" key={service.id}><span className="marketplace-category">{service.category}</span><h3>{service.service_name}</h3><p>{service.description}</p><div className="marketplace-provider"><b>{service.provider_name}</b><small>{service.provider_city} · {service.service_area}</small></div><div className="marketplace-card-bottom"><strong>{service.price_amount===null?"Sob consulta":"¥"+Number(service.price_amount).toLocaleString("ja-JP")}</strong><button type="button" className="button button-dark" onClick={()=>{if(!currentUser){setAuthMode("login");setShowRegistration(true);return;}if(profileAccountType!=="customer"){window.location.assign("/professional");return;}window.location.assign("/customer?service="+service.id);}}>Solicitar serviço ↗</button></div></article>)}</div>}</div></section>
    <section className="how-section" id="como-funciona"><div className="section"><div className="eyebrow eyebrow-muted">{t.simple}</div><h2>{t.howTitle}</h2><div className="steps-grid"><div className="step"><span>01</span><div className="step-icon">⌕</div><h3>{t.find}</h3><p>{t.findSub}</p></div><div className="step"><span>02</span><div className="step-icon">◎</div><h3>{t.know}</h3><p>{t.knowSub}</p></div><div className="step"><span>03</span><div className="step-icon">↗</div><h3>{t.connect}</h3><p>{t.connectSub}</p></div></div></div></section>
    <section className="provider-cta"><div className="provider-cta-inner"><div><div className="eyebrow">{t.providerEyebrow}</div><h2>{t.providerTitle}</h2><p>{t.providerSub}</p></div><button className="button button-white" type="button" onClick={() => { setAuthMode("signup"); setAccountType("provider"); setShowRegistration(true); }}>{t.registerInterest} <span>↗</span></button><div className="cta-decoration">つながる</div></div></section>
    <footer className="footer"><Link className="brand brand-footer" href="/" aria-label="MaisuApp"><img className="brand-symbol" src="/brand/maisuapp-icon.png" alt="" /><img className="brand-wordmark" src="/brand/maisuapp-wordmark.png" alt="MaisuApp" /></Link><span>{t.footer}</span><div><a href="#como-funciona">{t.how}</a><a href="mailto:hello@maisuapp.com">{t.contact}</a><span>© 2027 MaisuApp</span></div></footer>
    {showRegistration && <div className="registration-backdrop" role="presentation" onMouseDown={(event) => { if (event.target === event.currentTarget) setShowRegistration(false); }}><section className="registration-modal account-modal" role="dialog" aria-modal="true" aria-labelledby="registration-title"><button className="registration-close" type="button" onClick={() => setShowRegistration(false)}>×</button>
      <div className="eyebrow eyebrow-muted">MAISUAPP ACCOUNT</div>
      {currentUser && !currentUser.is_anonymous ? <>
        <h2 id="registration-title">{language === "ja" ? "マイアカウント" : "Minha conta"}</h2>
        <p>{profileName || currentUser.email}</p>
        <div className="account-status"><b>{language === "ja" ? "メール" : "E-mail"}:</b> {currentUser.email}<br/><b>{language === "ja" ? "事業者プロフィール" : "Perfil profissional"}:</b> {providerStatus ? (providerStatus === "pending" ? (language === "ja" ? "審査中" : "Aguardando análise") : providerStatus) : (language === "ja" ? "未登録" : "Não cadastrado")}</div>
        <button className="button button-dark registration-submit" type="button" onClick={signOut}>{language === "ja" ? "ログアウト" : "Sair da conta"}</button>
      </> : registrationSent ? <>
        <div className="confirmation-success" role="status">
          <div className="confirmation-check">✓</div>
          <h2 id="registration-title">{language === "ja" ? "確認メールを送信しました" : "Cadastro quase concluído!"}</h2>
          <p>{language === "ja" ? "受信トレイを確認し、メール内のリンクをクリックしてメールアドレスを確認してください。" : "Enviamos um link de confirmação para seu e-mail. Abra a mensagem e clique no link para ativar sua conta."}</p>
          <p className="confirmation-hint">{language === "ja" ? "確認後、MaisuAppに戻り、登録したメールアドレスでログインできます。" : "Depois da confirmação, você poderá entrar no MaisuApp com seu e-mail e senha. Seu perfil profissional seguirá aguardando análise."}</p>
          <button className="button button-dark registration-submit" type="button" onClick={() => { setRegistrationSent(false); setShowRegistration(false); setAuthMode("login"); }}>Entendi</button>
        </div>
      </> : <>
        <h2 id="registration-title">{authMode === "login" ? (language === "ja" ? "ログイン" : "Entrar na sua conta") : (language === "ja" ? "アカウントを作成" : "Criar sua conta")}</h2>
        <p>{authMode === "login" ? (language === "ja" ? "メールアドレスとパスワードを入力してください。" : "Acesse sua conta com seu e-mail e senha.") : (language === "ja" ? "お客様または事業者として登録できます。" : "Cadastre-se como cliente ou profissional. Seus dados serão salvos com segurança.")}</p>
        <div className="account-tabs"><button type="button" className={authMode === "signup" ? "active" : ""} onClick={() => {setAuthMode("signup");setAuthError("");setAuthNotice("");}}>{language === "ja" ? "新規登録" : "Criar conta"}</button><button type="button" className={authMode === "login" ? "active" : ""} onClick={() => {setAuthMode("login");setAuthError("");setAuthNotice("");}}>{language === "ja" ? "ログイン" : "Entrar"}</button></div>
        <form onSubmit={submitAccount}>
          {authMode === "signup" && <>
            <label>{language === "ja" ? "アカウントの種類" : "Quero me cadastrar como"}<select value={accountType} onChange={e=>setAccountType(e.target.value as "customer"|"provider")}><option value="customer">{language === "ja" ? "サービスを利用するお客様" : "Cliente"}</option><option value="provider">{language === "ja" ? "サービスを提供する事業者" : "Profissional / prestador"}</option></select></label>
            <label>{language === "ja" ? "氏名" : "Nome completo"} *<input value={name} onChange={e=>setName(e.target.value)} minLength={2} required autoComplete="name"/></label>
            <label>{language === "ja" ? "電話番号" : "Telefone"}<input value={phone} onChange={e=>setPhone(e.target.value)} autoComplete="tel" placeholder="+81..."/></label>
            {accountType === "provider" && <>
              <label>{language === "ja" ? "事業名 / 屋号" : "Nome profissional ou da empresa"} *<input value={businessName} onChange={e=>setBusinessName(e.target.value)} required minLength={2}/></label>
              <label>{language === "ja" ? "サービスカテゴリー" : "Categoria do serviço"}<select value={category} onChange={e=>setCategory(e.target.value)}>{["Casa & reformas","Automotivo","Idiomas & apoio","Tecnologia","Aulas & cursos","Limpeza","Beleza & bem-estar","Transporte","Outros serviços"].map(x=><option key={x}>{x}</option>)}</select></label>
              <label>{language === "ja" ? "対応地域 / 市区町村" : "Cidade de atendimento"} *<input value={city} onChange={e=>setCity(e.target.value)} required minLength={2} placeholder="Izumo, Shimane"/></label>
              <label>{language === "ja" ? "サービス内容" : "Descrição do serviço"} *<textarea value={description} onChange={e=>setDescription(e.target.value)} minLength={20} required rows={3} placeholder={language === "ja" ? "サービス内容、経験、対応可能な業務..." : "Descreva seu serviço e experiência (mínimo 20 caracteres)."}/></label>
            </>}
          </>}
          <label>E-mail *<input type="email" value={email} onChange={e=>setEmail(e.target.value)} required autoComplete="email"/></label>
          <label>{language === "ja" ? "パスワード（8文字以上）" : "Senha (mínimo 8 caracteres)"} *<input type="password" value={password} onChange={e=>setPassword(e.target.value)} minLength={8} required autoComplete={authMode === "login" ? "current-password" : "new-password"}/></label>
          {authMode === "login" && <button type="button" className="password-reset-link" disabled={resetBusy || !email.trim()} onClick={async()=>{if(!supabase)return;setResetBusy(true);setResetNotice("");setAuthError("");const {error}=await supabase.auth.resetPasswordForEmail(email.trim(),{redirectTo:window.location.origin+"/auth/callback?next=/auth/reset-password"});if(error)setAuthError(error.message);else setResetNotice("Enviamos um link de redefinição para seu e-mail. Verifique também a caixa de spam.");setResetBusy(false);}}>{resetBusy?"Enviando link...":"Esqueci minha senha"}</button>}
          {resetNotice && <p className="form-success" role="status">{resetNotice}</p>}
          {authError && <p className="form-error" role="alert">{authError}</p>}
          {authNotice && <p className="form-success" role="status">{authNotice}</p>}
          <button className="button button-dark registration-submit" type="submit" disabled={authBusy}>{authBusy ? (language === "ja" ? "処理中..." : "Processando...") : authMode === "login" ? (language === "ja" ? "ログイン" : "Entrar") : (language === "ja" ? "アカウントを作成" : "Criar cadastro")} <span>↗</span></button>
          <small className="form-note">{language === "ja" ? "事業者プロフィールは公開前に確認されます。" : "Os dados são salvos no Supabase. Perfis profissionais aguardam aprovação antes da publicação."}</small>
        </form>
      </>}
    </section></div>}
  </main>;
}
