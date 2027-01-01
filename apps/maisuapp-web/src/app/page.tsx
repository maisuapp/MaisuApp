"use client";
import Link from "next/link";
import { useMemo, useState } from "react";

const prefectures = [
  { code: "all", name: "Toda Chūgoku" }, { code: "31", name: "Tottori" },
  { code: "32", name: "Shimane" }, { code: "33", name: "Okayama" },
  { code: "34", name: "Hiroshima" }, { code: "35", name: "Yamaguchi" },
];
const categories = [
  { icon: "🏠", name: "Casa & reformas", sub: "Manutenção, limpeza e mudanças" },
  { icon: "🚗", name: "Automotivo", sub: "Mecânica, pneus e shaken" },
  { icon: "🗣️", name: "Idiomas & apoio", sub: "Tradução e interpretação" },
  { icon: "💻", name: "Tecnologia", sub: "Computadores e suporte digital" },
  { icon: "📚", name: "Aulas & cursos", sub: "Aprendizado e desenvolvimento" },
  { icon: "✨", name: "Outros serviços", sub: "Profissionais da sua região" },
];

export default function Home() {
  const [region, setRegion] = useState("all");
  const [query, setQuery] = useState("");
  const [language, setLanguage] = useState<"pt" | "ja">("pt");
  const selectedRegion = useMemo(() => prefectures.find((p) => p.code === region)?.name ?? "Toda Chūgoku", [region]);
  return <main>
    <header className="topbar">
      <Link className="brand" href="/" aria-label="MaisuApp início"><span className="brand-mark">M</span><span>maisu<span className="brand-light">app</span></span></Link>
      <nav className="nav-links" aria-label="Navegação principal"><a href="#categorias">Explorar serviços</a><a href="#como-funciona">Como funciona</a><a href="#profissionais">Sou profissional</a></nav>
      <div className="top-actions"><button className="language" onClick={() => setLanguage(language === "pt" ? "ja" : "pt")}>{language === "pt" ? "PT" : "日本語"} <span>⌄</span></button><a className="login-link" href="#profissionais">Entrar</a><a className="button button-dark button-small" href="#profissionais">Oferecer serviços <span>↗</span></a></div>
    </header>
    <section className="hero"><div className="hero-orb orb-one" /><div className="hero-orb orb-two" /><div className="hero-inner">
      <div className="eyebrow"><span className="eyebrow-dot" /> CONECTANDO PESSOAS E SERVIÇOS NO JAPÃO</div>
      <h1>O profissional certo.<br /><em>Mais perto de você.</em></h1>
      <p className="hero-copy">Descubra serviços locais, compare opções e encontre quem pode ajudar — em toda a região de Chūgoku.</p>
      <div className="search-panel"><div className="search-input-wrap"><span className="search-icon">⌕</span><input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Qual serviço você está procurando?" aria-label="Buscar serviço" /></div><div className="search-divider" /><label className="region-select"><span className="pin">⌖</span><select value={region} onChange={(e) => setRegion(e.target.value)} aria-label="Selecionar província">{prefectures.map((p) => <option key={p.code} value={p.code}>{p.name}</option>)}</select></label><a className="button button-accent search-button" href="#resultados">Buscar serviços <span>→</span></a></div>
      <div className="hero-meta"><span><b>5</b> províncias</span><i /><span><b>1</b> lugar para encontrar soluções</span><span className="hero-note">Para residentes japoneses e estrangeiros</span></div>
    </div><div className="hero-stamp"><span>LOCAL</span><b>つながる</b><span>TOGETHER</span></div></section>
    <section className="trust-strip"><div className="trust-inner"><div className="trust-intro">UMA NOVA FORMA DE ENCONTRAR AJUDA</div><div className="trust-item"><span className="trust-icon">⌖</span><span><b>Perto de você</b><small>Serviços da sua região</small></span></div><div className="trust-item"><span className="trust-icon">◎</span><span><b>Mais transparência</b><small>Informações claras</small></span></div><div className="trust-item"><span className="trust-icon">↗</span><span><b>Mais possibilidades</b><small>Conexões que facilitam</small></span></div></div></section>
    <section className="section categories-section" id="categorias"><div className="section-heading"><div><div className="eyebrow eyebrow-muted">EXPLORE POR CATEGORIA</div><h2>O que você precisa resolver?</h2><p>Encontre a categoria certa e comece por aí.</p></div><a className="text-link" href="#resultados">Ver todas as categorias <span>→</span></a></div><div className="category-grid">{categories.map((c, i) => <a className="category-card" href="#resultados" key={c.name} onClick={() => setQuery(c.name)}><span className={"category-icon category-" + i}>{c.icon}</span><span className="category-title">{c.name}</span><span className="category-sub">{c.sub}</span><span className="category-arrow">↗</span></a>)}</div></section>
    <section className="results-section" id="resultados"><div className="section results-inner" id="profissionais"><div className="section-heading"><div><div className="eyebrow eyebrow-muted">DESCOBERTA LOCAL</div><h2>Serviços em {selectedRegion}</h2><p>Estamos preparando o catálogo regional com informações empresariais e perfis autorizados.</p></div><span className="coming-pill"><span /> Catálogo em preparação</span></div><div className="empty-state"><div className="empty-illustration"><span>⌕</span><i /><b /></div><h3>{query ? `Estamos preparando resultados para “${query}”.` : "Sua próxima solução começa aqui."}</h3><p>Os perfis serão exibidos após a verificação das informações e das permissões de publicação. Nenhuma empresa é apresentada como verificada sem confirmação.</p><a className="button button-dark" href="mailto:hello@maisuapp.com?subject=Cadastro%20de%20profissional">Quero cadastrar meu serviço <span>↗</span></a></div></div></section>
    <section className="how-section" id="como-funciona"><div className="section"><div className="eyebrow eyebrow-muted">SIMPLES ASSIM</div><h2>Uma conexão. Novas possibilidades.</h2><div className="steps-grid"><div className="step"><span>01</span><div className="step-icon">⌕</div><h3>Encontre</h3><p>Busque por serviço, categoria ou região.</p></div><div className="step"><span>02</span><div className="step-icon">◎</div><h3>Conheça</h3><p>Confira informações e detalhes do profissional.</p></div><div className="step"><span>03</span><div className="step-icon">↗</div><h3>Conecte-se</h3><p>Entre em contato e combine diretamente.</p></div></div></div></section>
    <section className="provider-cta"><div className="provider-cta-inner"><div><div className="eyebrow">VOCÊ OFERECE SERVIÇOS?</div><h2>Seu trabalho merece<br />ser encontrado.</h2><p>Apresente seu negócio a novos clientes em toda a região de Chūgoku.</p></div><a className="button button-white" href="mailto:hello@maisuapp.com?subject=Cadastro%20de%20profissional">Tenho interesse em cadastrar <span>↗</span></a><div className="cta-decoration">つながる</div></div></section>
    <footer className="footer"><Link className="brand brand-footer" href="/"><span className="brand-mark">M</span><span>maisu<span className="brand-light">app</span></span></Link><span>Conectando pessoas e serviços no Japão.</span><div><a href="#como-funciona">Como funciona</a><a href="mailto:hello@maisuapp.com">Contato</a><span>© 2027 MaisuApp</span></div></footer>
  </main>;
}
