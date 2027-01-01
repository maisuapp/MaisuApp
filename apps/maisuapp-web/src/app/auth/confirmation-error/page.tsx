import Link from "next/link";

export default function ConfirmationErrorPage() {
  return <main className="auth-result-page">
    <section className="auth-result-card">
      <div className="confirmation-error-mark">!</div>
      <p className="eyebrow eyebrow-muted">MAISUAPP ACCOUNT</p>
      <h1>Não foi possível confirmar o e-mail</h1>
      <p>O link pode ter expirado ou já ter sido utilizado. Tente entrar na sua conta ou solicite um novo e-mail de confirmação.</p>
      <Link className="button button-dark" href="/">Voltar ao MaisuApp</Link>
    </section>
  </main>;
}
