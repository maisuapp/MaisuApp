import Link from "next/link";

export default function ConfirmedPage() {
  return <main className="auth-result-page">
    <section className="auth-result-card">
      <div className="confirmation-check">✓</div>
      <p className="eyebrow eyebrow-muted">MAISUAPP ACCOUNT</p>
      <h1>E-mail confirmado com sucesso!</h1>
      <p>Seu endereço de e-mail foi verificado e sua conta está ativa.</p>
      <p className="confirmation-hint">Se você se cadastrou como profissional, seu perfil continuará aguardando análise antes de ser publicado no catálogo.</p>
      <Link className="button button-dark" href="/">Voltar ao MaisuApp</Link>
    </section>
  </main>;
}
