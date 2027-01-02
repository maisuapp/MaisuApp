'use strict';
const $ = id => document.getElementById(id);
const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function call(path, options = {}) {
  const res = await fetch(path, { ...options, headers: { Accept:'application/json', ...(options.body ? {'Content-Type':'application/json'} : {}) } });
  const data = await res.json().catch(()=>({}));
  if (!res.ok) throw new Error(data.message || 'Falha na operação.');
  return data;
}
async function loadRequests() {
  const root = $('admin-requests');
  try {
    const data = await call('/api/admin/requests');
    const rows = data.data || [];
    root.innerHTML = rows.length ? rows.map(row => {
      const client = row.client || {};
      const details = row.service_details || {};
      const protocol = esc(row.protocol);
      return '<article class="history-card"><div class="history-top"><div><h3>'+esc(details.title || 'Solicitação')+'</h3><span class="protocol">'+protocol+'</span></div><span class="pending-tag">'+esc(row.status_label_pt || row.status)+'</span></div><p><strong>Cliente:</strong> '+esc(client.name)+' · '+esc(client.contact)+'<br><strong>Local:</strong> '+esc(client.city)+'<br><strong>Data desejada:</strong> '+esc(client.preferred_date)+'</p><p>'+esc(details.description_pt)+'</p><div class="empty-actions"><button class="button secondary" data-request="'+protocol+'" data-status="contacted">Marcar contato realizado</button><button class="button secondary" data-request="'+protocol+'" data-status="closed">Encerrar</button></div></article>';
    }).join('') : '<div class="empty-state"><strong>Nenhuma solicitação registrada.</strong></div>';
  } catch (e) { root.innerHTML='<div class="empty-state">'+esc(e.message)+'</div>'; }
}
async function loadSignups() {
  const root = $('admin-signups');
  try {
    const data = await call('/api/admin/provider-signups');
    const rows = data.data || [];
    root.innerHTML = rows.length ? rows.map(row => {
      const id = esc(row.id);
      const pending = row.status === 'pending_verification';
      return '<article class="history-card"><div class="history-top"><div><h3>'+esc(row.name)+'</h3><span class="protocol">'+esc(row.category)+' · '+esc(row.city)+'</span></div><span class="pending-tag">'+esc(row.status)+'</span></div><p><strong>Contato:</strong> '+esc(row.contact)+'<br><strong>E-mail:</strong> '+esc(row.email || 'Não informado')+'<br><strong>Experiência:</strong> '+esc(row.experience || 'Não informada')+'<br><strong>Preço base:</strong> '+(row.base_price_jpy ? '¥'+Number(row.base_price_jpy).toLocaleString('ja-JP') : 'Não informado')+'</p><p>'+esc(row.description)+'</p>'+(pending ? '<div class="form-grid"><label class="field"><span>URL de evidência da verificação *</span><input id="evidence-'+id+'" type="url" placeholder="https://..." maxlength="500"></label><label class="consent"><input id="confirm-'+id+'" type="checkbox"><span>Confirmei identidade, credenciais e autorização de divulgação.</span></label></div><div class="empty-actions"><button class="button primary" data-signup="'+id+'" data-decision="approve">Aprovar e publicar</button><button class="button secondary" data-signup="'+id+'" data-decision="reject">Recusar</button></div>' : (row.verification_evidence_url ? '<p><a href="'+esc(row.verification_evidence_url)+'" target="_blank" rel="noopener noreferrer">Abrir evidência</a></p>' : ''))+'</article>';
    }).join('') : '<div class="empty-state"><strong>Nenhum cadastro recebido.</strong></div>';
  } catch (e) { root.innerHTML='<div class="empty-state">'+esc(e.message)+'</div>'; }
}
document.addEventListener('click', async event => {
  const requestButton = event.target.closest('[data-request]');
  if (requestButton) {
    requestButton.disabled = true;
    try {
      await call('/api/admin/requests/'+encodeURIComponent(requestButton.dataset.request)+'/status',{method:'POST',body:JSON.stringify({status:requestButton.dataset.status})});
      await loadRequests();
    } catch(e) { alert(e.message); requestButton.disabled=false; }
    return;
  }
  const signupButton = event.target.closest('[data-signup]');
  if (signupButton) {
    signupButton.disabled = true;
    const id = signupButton.dataset.signup;
    const decision = signupButton.dataset.decision;
    const body = { decision };
    if (decision === 'approve') {
      body.evidence_url = $('evidence-'+id).value.trim();
      body.confirmed_identity = $('confirm-'+id).checked;
    }
    try {
      const result = await call('/api/admin/provider-signups/'+encodeURIComponent(id)+'/review',{method:'POST',body:JSON.stringify(body)});
      alert(result.message);
      await Promise.all([loadSignups(),loadRequests()]);
    } catch(e) { alert(e.message); signupButton.disabled=false; }
  }
});
$('reload-requests').addEventListener('click',loadRequests);
$('reload-signups').addEventListener('click',loadSignups);
document.addEventListener('DOMContentLoaded',()=>Promise.all([loadRequests(),loadSignups()]));
