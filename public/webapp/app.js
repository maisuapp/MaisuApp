'use strict';

const API = '';
const SESSION_KEY = 'maisuapp_session_id';
const $ = id => document.getElementById(id);

function sessionId() {
  let value = localStorage.getItem(SESSION_KEY);
  if (!value) {
    value = window.crypto && crypto.randomUUID
      ? crypto.randomUUID()
      : 'maisu-' + Date.now() + '-' + Math.random().toString(36).slice(2);
    localStorage.setItem(SESSION_KEY, value);
  }
  return value;
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  })[ch]);
}

function localPreviewFallback(path, options = {}) {
  const method = options.method || 'GET';
  const body = options.body ? JSON.parse(options.body) : {};
  const getRows = key => {
    try { const value = JSON.parse(localStorage.getItem(key) || '[]'); return Array.isArray(value) ? value : []; }
    catch { return []; }
  };
  const setRows = (key, rows) => localStorage.setItem(key, JSON.stringify(rows));
  if (path === '/api/health') return { status: 'ok', mode: 'browser_preview', verified_providers_available: 0 };
  if (path.startsWith('/api/professionals') && method === 'GET') return { status: 1, total: 0, data: [] };
  if (path.startsWith('/api/service-requests') && method === 'GET') {
    const rows = getRows('maisuapp_preview_requests').filter(row => row.session_id === sessionId());
    return { status: 1, total: rows.length, data: rows };
  }
  if (path === '/api/service-requests' && method === 'POST') {
    if (body.privacy_consent !== true || !body.client_name || !body.client_contact || !body.city || !body.service_details) throw new Error('Preencha os dados obrigatórios e aceite o aviso de privacidade.');
    const rows = getRows('maisuapp_preview_requests');
    const protocol = 'MAISU-PREVIEW-' + Date.now().toString(36).toUpperCase();
    rows.unshift({
      protocol, created_at: new Date().toISOString(), status: 'browser_preview',
      status_label_pt: 'Salvo neste navegador — não enviado',
      session_id: body.session_id,
      client: { name: body.client_name, city: body.city, preferred_date: body.preferred_date },
      professional: { name: 'Equipe MaisuApp — triagem não conectada' },
      service_details: { title: body.service_title, description_pt: body.service_details, budget_estimate: body.budget_estimate }
    });
    setRows('maisuapp_preview_requests', rows);
    return { status: 1, protocol, message: 'Solicitação salva somente neste navegador. Ela não foi enviada à equipe nem a prestadores.' };
  }
  if (path === '/api/provider-signups' && method === 'POST') {
    if (body.privacy_consent !== true || !body.name || !body.category || !body.city || !body.contact || !body.description) throw new Error('Preencha os dados obrigatórios e aceite o aviso de privacidade.');
    const rows = getRows('maisuapp_preview_signups');
    const signupId = 'PREVIEW-' + Date.now().toString(36).toUpperCase();
    rows.unshift({ ...body, id: signupId, status: 'pending_verification', created_at: new Date().toISOString() });
    setRows('maisuapp_preview_signups', rows);
    return { status: 1, signup_id: signupId, message: 'Cadastro salvo somente neste navegador. Não foi enviado à equipe e não está publicado.' };
  }
  if (path === '/api/ai/translate' && method === 'POST') {
    const normalized = String(body.text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[.,!?;:]/g, '').replace(/\s+/g, ' ').trim();
    const phrases = {
      'ola': 'こんにちは。', 'bom dia': 'おはようございます。', 'boa tarde': 'こんにちは。',
      'boa noite': 'こんばんは。', 'obrigado': 'ありがとうございます。', 'obrigada': 'ありがとうございます。',
      'quanto tempo demora o servico': '作業にはどのくらい時間がかかりますか？',
      'voce emite nota ou recibo': '領収書を発行していただけますか？',
      'esta disponivel no sabado': '土曜日はご対応可能でしょうか？'
    };
    if (phrases[normalized]) return { status: 1, translated_text: phrases[normalized], translation_type: 'phrasebook' };
    throw new Error('Frase não encontrada no glossário. A tradução automática ainda não está configurada.');
  }
  throw new Error('Este recurso ainda não está disponível nesta prévia web.');
}

async function api(path, options = {}) {
  try {
    const response = await fetch(API + path, {
      ...options,
      headers: { Accept: 'application/json', ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...(options.headers || {}) }
    });
    const payload = await response.json().catch(() => ({}));
    if (response.status === 404) return localPreviewFallback(path, options);
    if (!response.ok) throw new Error(payload.message || 'Não foi possível concluir a operação.');
    return payload;
  } catch (error) {
    if (error instanceof TypeError) return localPreviewFallback(path, options);
    throw error;
  }
}

function setStatus(id, message, type = 'info') {
  const el = $(id);
  if (!el) return;
  el.textContent = message;
  el.className = 'form-status ' + type;
}

function providerCard(provider) {
  const name = escapeHtml(provider.business_name || provider.name || 'Prestador');
  const category = escapeHtml(provider.category_pt || provider.category || 'Serviço');
  const city = escapeHtml(provider.city || 'Localização não informada');
  const bio = escapeHtml(provider.bio || 'Descrição não informada.');
  const website = typeof provider.website === 'string' && /^https?:\/\//i.test(provider.website)
    ? '<a href="' + escapeHtml(provider.website) + '" target="_blank" rel="noopener noreferrer">Site / fonte pública</a>'
    : '';
  const rating = provider.rating ? '<span>★ ' + escapeHtml(provider.rating) + ' (' + escapeHtml(provider.review_count || 0) + ' avaliações informadas)</span>' : '';
  const price = provider.base_price_jpy ? '<span>¥' + Number(provider.base_price_jpy).toLocaleString('ja-JP') + ' · valor informado</span>' : '<span>Orçamento sob consulta</span>';
  return '<article class="provider-card"><span class="verified-tag">Verificação concluída</span><h3>' + name + '</h3><p class="provider-category">' + category + '</p><p class="provider-city">' + city + '</p><p>' + bio + '</p><div class="provider-meta">' + rating + price + '</div>' + website + '</article>';
}

async function loadProviders(filters = {}) {
  const container = $('provider-results');
  if (!container) return;
  container.innerHTML = '<div class="empty-state"><strong>Consultando catálogo...</strong></div>';
  const params = new URLSearchParams();
  if (filters.search) params.set('search', filters.search);
  if (filters.city) params.set('city', filters.city);
  if (filters.category && filters.category !== 'all') params.set('category', filters.category);
  try {
    const result = await api('/api/professionals' + (params.toString() ? '?' + params.toString() : ''));
    const rows = Array.isArray(result.data) ? result.data : [];
    $('provider-count').textContent = rows.length + (rows.length === 1 ? ' perfil' : ' perfis');
    if (!rows.length) {
      container.innerHTML = '<div class="empty-state"><strong>Nenhum prestador com verificação concluída foi encontrado.</strong><p>Você pode registrar uma solicitação para triagem manual ou enviar um cadastro de prestador. Nenhum perfil fictício será exibido.</p><div class="empty-actions"><a class="button secondary" href="#solicitar">Solicitar serviço</a><a class="button secondary" href="#prestador">Cadastrar prestador</a></div></div>';
      return;
    }
    container.innerHTML = rows.map(providerCard).join('');
  } catch (error) {
    $('provider-count').textContent = 'Indisponível';
    container.innerHTML = '<div class="empty-state"><strong>Não foi possível carregar o catálogo.</strong><p>' + escapeHtml(error.message) + '</p></div>';
  }
}

async function loadHistory() {
  const container = $('request-history');
  if (!container) return;
  try {
    const result = await api('/api/service-requests?session_id=' + encodeURIComponent(sessionId()));
    const rows = Array.isArray(result.data) ? result.data : [];
    if (!rows.length) {
      container.innerHTML = '<div class="empty-state"><strong>Nenhuma solicitação registrada nesta sessão.</strong><p>Os registros são locais e não são enviados a prestadores.</p></div>';
      return;
    }
    container.innerHTML = rows.map(row => {
      const title = escapeHtml(row.service_details && row.service_details.title || 'Solicitação de serviço');
      const city = escapeHtml(row.client && row.client.city || '');
      const protocol = escapeHtml(row.protocol || '');
      const date = row.created_at ? new Date(row.created_at).toLocaleString('pt-BR') : '';
      const status = escapeHtml(row.status_label_pt || 'Registro local — não enviado');
      const description = escapeHtml(row.service_details && row.service_details.description_pt || '');
      return '<article class="history-card"><div class="history-top"><div><h3>' + title + '</h3><span class="protocol">' + protocol + '</span></div><span class="pending-tag">' + status + '</span></div><p>' + description + '</p><small>' + city + ' · ' + escapeHtml(date) + '</small></article>';
    }).join('');
  } catch (error) {
    container.innerHTML = '<div class="empty-state"><strong>Não foi possível carregar o histórico.</strong><p>' + escapeHtml(error.message) + '</p></div>';
  }
}

async function checkHealth() {
  const el = $('health-status');
  try {
    const result = await api('/api/health');
    const mode = result.mode || 'browser_preview';
    const isLocal = mode === 'local_prototype';
    const isProduction = mode === 'production';
    const productionReady = isProduction && result.database_connected === true;
    const notice = $('deployment-notice');
    const adminLinks = document.querySelectorAll('.admin-link, a[href="admin.html"]');

    if (isLocal) {
      el.textContent = 'Servidor local ativo';
      if (notice) notice.hidden = true;
      adminLinks.forEach(link => { link.hidden = false; });
      $('hero-eyebrow').textContent = 'MVP LOCAL · DADOS NESTE COMPUTADOR';
      $('request-intro-note').textContent = 'A solicitação fica salva neste computador para triagem manual. Ela ainda não é enviada automaticamente a prestadores.';
      $('request-consent-copy').textContent = 'Autorizo o armazenamento local destes dados para testar o fluxo do MaisuApp. Entendo que a solicitação não será enviada automaticamente a um prestador.';
      $('provider-consent-copy').textContent = 'Confirmo que as informações são verdadeiras e autorizo o armazenamento local para análise. O perfil permanecerá privado até a verificação.';
      $('footer-mode').textContent = '© 2026 MaisuApp · Protótipo local';
      $('footer-disclaimer').textContent = 'Dados ficam neste computador; solicitações não são enviadas a prestadores.';
      $('request-submit-label').textContent = 'Registrar solicitação local';
    } else if (productionReady) {
      el.textContent = 'MVP online';
      if (notice) notice.hidden = true;
      adminLinks.forEach(link => { link.hidden = true; });
      $('hero-eyebrow').textContent = 'MAISUAPP · MVP';
      $('request-intro-note').textContent = 'Sua solicitação será registrada no sistema e encaminhada para triagem manual. O sistema ainda não envia pedidos automaticamente a prestadores.';
      $('request-consent-copy').textContent = 'Autorizo o armazenamento dos dados no sistema para análise da solicitação. Entendo que a equipe fará triagem manual e não haverá envio automático a prestadores.';
      $('provider-consent-copy').textContent = 'Confirmo que as informações são verdadeiras e autorizo o armazenamento no sistema para análise do cadastro. O perfil permanecerá privado até a verificação.';
      $('footer-mode').textContent = '© 2026 MaisuApp · MVP';
      $('footer-disclaimer').textContent = 'Solicitações e cadastros são armazenados no sistema e aguardam triagem manual.';
      $('request-submit-label').textContent = 'Enviar solicitação para triagem';
    } else if (isProduction) {
      el.textContent = 'Banco indisponível';
      el.className = 'status-pill offline';
      if (notice) {
        notice.hidden = false;
        notice.textContent = 'O servidor respondeu, mas o banco de dados não está conectado. Não envie dados reais até a conexão ser corrigida.';
      }
      adminLinks.forEach(link => { link.hidden = true; });
      $('hero-eyebrow').textContent = 'AMBIENTE EM CONFIGURAÇÃO';
    } else {
      el.textContent = 'Prévia web';
      if (notice) {
        notice.hidden = false;
        notice.textContent = 'Prévia web: cadastros e solicitações ficam somente neste navegador. Nada é enviado à equipe ou aos prestadores.';
      }
      adminLinks.forEach(link => { link.hidden = true; });
      $('hero-eyebrow').textContent = 'PRÉVIA WEB · DADOS NO NAVEGADOR';
      $('request-intro-note').textContent = 'Esta prévia salva sua solicitação apenas neste navegador. Ela não é transmitida à equipe ou a prestadores.';
      $('request-consent-copy').textContent = 'Autorizo o armazenamento destes dados somente neste navegador para testar a interface. Entendo que nada será enviado à equipe ou a prestadores.';
      $('provider-consent-copy').textContent = 'Confirmo que as informações são verdadeiras e autorizo o armazenamento somente neste navegador para testar o formulário. O cadastro não será enviado nem publicado.';
      $('footer-mode').textContent = '© 2026 MaisuApp · Prévia web';
      $('footer-disclaimer').textContent = 'Os dados desta prévia permanecem no navegador e não são enviados.';
      $('request-submit-label').textContent = 'Salvar rascunho neste navegador';
    }
    if (el.className.indexOf('offline') === -1) el.className = 'status-pill online';
  } catch {
    el.textContent = 'Servidor indisponível';
    el.className = 'status-pill offline';
  }
}

$('search-form').addEventListener('submit', event => {
  event.preventDefault();
  loadProviders({
    search: $('search-query').value.trim(),
    city: $('search-city').value.trim()
  });
});

$('request-form').addEventListener('submit', async event => {
  event.preventDefault();
  const button = event.currentTarget.querySelector('button[type="submit"]');
  button.disabled = true;
  setStatus('request-status', 'Registrando solicitação...', 'info');
  const body = {
    session_id: sessionId(),
    client_name: $('request-name').value.trim(),
    client_contact: $('request-contact').value.trim(),
    city: $('request-city').value.trim(),
    service_title: $('request-category').value,
    preferred_date: $('request-date').value.trim(),
    budget_estimate: $('request-budget').value.trim(),
    service_details: $('request-details').value.trim(),
    privacy_consent: $('request-consent').checked
  };
  try {
    const result = await api('/api/service-requests', { method: 'POST', body: JSON.stringify(body) });
    setStatus('request-status', result.message + ' Protocolo: ' + result.protocol, 'success');
    event.currentTarget.reset();
    await loadHistory();
  } catch (error) {
    setStatus('request-status', error.message, 'error');
  } finally {
    button.disabled = false;
  }
});

$('provider-form').addEventListener('submit', async event => {
  event.preventDefault();
  const button = event.currentTarget.querySelector('button[type="submit"]');
  button.disabled = true;
  setStatus('provider-status', 'Salvando cadastro para análise...', 'info');
  const body = {
    name: $('provider-name').value.trim(),
    category: $('provider-category').value,
    city: $('provider-city').value.trim(),
    contact: $('provider-contact').value.trim(),
    email: $('provider-email').value.trim(),
    experience: $('provider-experience').value.trim(),
    base_price_jpy: $('provider-price').value,
    description: $('provider-description').value.trim(),
    privacy_consent: $('provider-consent').checked
  };
  try {
    const result = await api('/api/provider-signups', { method: 'POST', body: JSON.stringify(body) });
    setStatus('provider-status', result.message + ' Código: ' + result.signup_id, 'success');
    event.currentTarget.reset();
  } catch (error) {
    setStatus('provider-status', error.message, 'error');
  } finally {
    button.disabled = false;
  }
});

$('phrasebook-form').addEventListener('submit', async event => {
  event.preventDefault();
  const output = $('phrasebook-output');
  output.textContent = 'Consultando glossário...';
  try {
    const result = await api('/api/ai/translate', {
      method: 'POST',
      body: JSON.stringify({ text: $('phrasebook-input').value.trim(), source_lang: 'pt', target_lang: 'ja' })
    });
    output.textContent = result.translated_text || 'Frase não encontrada.';
  } catch (error) {
    output.textContent = error.message;
  }
});

$('refresh-history').addEventListener('click', loadHistory);

document.addEventListener('DOMContentLoaded', async () => {
  sessionId();
  await Promise.all([checkHealth(), loadProviders(), loadHistory()]);
});
