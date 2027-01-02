'use strict';

const http = require('node:http');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const PORT = Number(process.env.PORT || 3901);
const HOST = '127.0.0.1';
const STATIC_DIR = path.resolve(__dirname, '..', 'public', 'webapp');
const DATA_DIR = path.resolve(process.env.MAISU_DATA_DIR || path.join(__dirname, '..', 'storage', 'app', 'maisuapp-local'));
const FILES = {
  professionals: path.join(DATA_DIR, 'professionals.json'),
  requests: path.join(DATA_DIR, 'service_requests.json'),
  signups: path.join(DATA_DIR, 'provider_signups.json')
};
const MAX_BODY_BYTES = 16 * 1024;
const rateLimits = new Map();

fs.mkdirSync(DATA_DIR, { recursive: true });
for (const file of Object.values(FILES)) {
  if (!fs.existsSync(file)) fs.writeFileSync(file, '[]\n', 'utf8');
}

function readArray(file) {
  try {
    const parsed = JSON.parse(fs.readFileSync(file, 'utf8'));
    return Array.isArray(parsed) ? parsed : [];
  } catch (error) {
    console.error('[MaisuApp] Could not read local data file:', path.basename(file), error.message);
    return [];
  }
}

function writeArray(file, rows) {
  const temp = file + '.' + crypto.randomUUID() + '.tmp';
  fs.writeFileSync(temp, JSON.stringify(rows, null, 2) + '\n', { encoding: 'utf8', mode: 0o600 });
  fs.renameSync(temp, file);
}

function sendJson(res, statusCode, payload) {
  res.writeHead(statusCode, {
    'Content-Type': 'application/json; charset=utf-8',
    'Cache-Control': 'no-store',
    'X-Content-Type-Options': 'nosniff'
  });
  res.end(JSON.stringify(payload));
}

function isRateLimited(req, route, max = 8, windowMs = 60_000) {
  const ip = req.socket.remoteAddress || 'local';
  const key = route + ':' + ip;
  const now = Date.now();
  const record = rateLimits.get(key);
  if (!record || now - record.startedAt >= windowMs) {
    rateLimits.set(key, { startedAt: now, count: 1 });
    return false;
  }
  record.count += 1;
  return record.count > max;
}

function readBody(req) {
  return new Promise((resolve, reject) => {
    let body = '';
    let size = 0;
    req.on('data', chunk => {
      size += chunk.length;
      if (size > MAX_BODY_BYTES) {
        reject(Object.assign(new Error('Payload too large'), { statusCode: 413 }));
        req.destroy();
        return;
      }
      body += chunk.toString('utf8');
    });
    req.on('end', () => {
      if (!body) return resolve({});
      try {
        const parsed = JSON.parse(body);
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
          return reject(Object.assign(new Error('Invalid JSON object'), { statusCode: 400 }));
        }
        resolve(parsed);
      } catch {
        reject(Object.assign(new Error('Invalid JSON'), { statusCode: 400 }));
      }
    });
    req.on('error', reject);
  });
}

function normalize(value, max = 200) {
  return typeof value === 'string' ? value.trim().slice(0, max) : '';
}

function verifiedProviders(filters = {}) {
  let rows = readArray(FILES.professionals).filter(p => {
    if (!p || p.verified !== true || p.candidate_only === true ||
        p.verification_status !== 'verified' || !p.verified_at || p.status !== 'active') {
      return false;
    }
    try {
      const evidence = new URL(p.verification_evidence_url);
      return evidence.protocol === 'https:' || evidence.protocol === 'http:';
    } catch {
      return false;
    }
  });

  if (filters.category && filters.category !== 'all') {
    rows = rows.filter(p => p.category_id === filters.category || p.category === filters.category);
  }
  if (filters.city) {
    const city = filters.city.toLowerCase();
    rows = rows.filter(p =>
      String(p.city || '').toLowerCase().includes(city) ||
      (Array.isArray(p.area_coverage) && p.area_coverage.some(a => String(a || '').toLowerCase().includes(city)))
    );
  }
  if (filters.search) {
    const q = filters.search.toLowerCase();
    rows = rows.filter(p =>
      [p.name, p.business_name, p.category, p.category_pt, p.city, p.bio]
        .some(value => String(value || '').toLowerCase().includes(q))
    );
  }

  return rows.map(p => ({
    id: p.id,
    name: p.name || p.business_name || 'Prestador',
    business_name: p.business_name || null,
    category: p.category || p.category_pt || 'Serviço',
    category_id: p.category_id || null,
    category_pt: p.category_pt || p.category || 'Serviço',
    category_ja: p.category_ja || null,
    category_en: p.category_en || null,
    city: p.city || null,
    prefecture: p.prefecture || null,
    area_coverage: Array.isArray(p.area_coverage) ? p.area_coverage : [],
    avatar: p.avatar || null,
    rating: Number.isFinite(Number(p.rating)) && Number(p.rating) > 0 ? Number(p.rating) : null,
    review_count: Number.isFinite(Number(p.review_count)) ? Number(p.review_count) : 0,
    distance_km: null,
    languages: Array.isArray(p.languages) ? p.languages : [],
    website: p.website || null,
    base_price_jpy: Number.isFinite(Number(p.base_price_jpy)) && Number(p.base_price_jpy) > 0 ? Number(p.base_price_jpy) : null,
    bio: p.bio || '',
    verified: true,
    badges: ['Verificação concluída']
  }));
}

function detectCategory(prompt) {
  const q = prompt.toLowerCase();
  if (/eletri|ar-condicionado|aircon|tomada|エアコン|電気/.test(q)) return 'eletrica';
  if (/trad|shiyakusho|prefeitura|visto|interprete|通訳|ビザ/.test(q)) return 'traducao';
  if (/mecanic|carro|shaken|pneu|車検|整備/.test(q)) return 'mecanica';
  if (/limp|mudan|faxina|taikyo|清掃|引越/.test(q)) return 'limpeza';
  return null;
}

const phrasebook = {
  'ola': 'こんにちは。',
  'bom dia': 'おはようございます。',
  'boa tarde': 'こんにちは。',
  'boa noite': 'こんばんは。',
  'obrigado': 'ありがとうございます。',
  'obrigada': 'ありがとうございます。',
  'qual o orcamento para a troca do ar condicionado': 'エアコンの交換・設置のお見積もりをお願いできますか？',
  'quanto tempo demora o servico': '作業にはどのくらい時間がかかりますか？',
  'voce emite nota ou recibo': '領収書を発行していただけますか？',
  'esta disponivel no sabado': '土曜日はご対応可能でしょうか？'
};

async function handleApi(req, res, pathname, searchParams) {
  if (pathname === '/api/health' && req.method === 'GET') {
    return sendJson(res, 200, {
      status: 'ok',
      mode: 'local_prototype',
      version: '0.4.0',
      verified_providers_available: verifiedProviders().length
    });
  }

  if (pathname === '/api/professionals' && req.method === 'GET') {
    const data = verifiedProviders({
      search: normalize(searchParams.get('search'), 120),
      category: normalize(searchParams.get('category'), 60),
      city: normalize(searchParams.get('city'), 100)
    });
    return sendJson(res, 200, { status: 1, total: data.length, data });
  }

  if (pathname === '/api/ai/matchmaking' && req.method === 'POST') {
    if (isRateLimited(req, 'search', 30)) return sendJson(res, 429, { status: 0, message: 'Muitas buscas. Aguarde um minuto.' });
    const body = await readBody(req);
    const prompt = normalize(body.prompt, 240);
    const city = normalize(body.location, 100);
    const category = detectCategory(prompt);
    const matches = verifiedProviders({ search: prompt, category: category || undefined, city });
    return sendJson(res, 200, {
      status: 1,
      detected_intent: {
        category,
        summary_analysis: matches.length
          ? matches.length + ' prestador(es) com verificação concluída.'
          : 'Nenhum prestador verificado foi encontrado. Você pode registrar uma solicitação para triagem manual.'
      },
      inside_app_professionals: matches
    });
  }

  if (pathname === '/api/scrape-online' && req.method === 'POST') {
    return sendJson(res, 410, {
      status: 0,
      message: 'A captura automática de dados externos está desativada. Perfis só entram no catálogo após origem documentada, autorização aplicável e verificação.'
    });
  }

  if (pathname === '/api/service-requests' && req.method === 'POST') {
    if (isRateLimited(req, 'service-request', 5)) return sendJson(res, 429, { status: 0, message: 'Limite de solicitações atingido. Tente novamente em um minuto.' });
    const body = await readBody(req);
    const sessionId = normalize(body.session_id, 100);
    const clientName = normalize(body.client_name, 120);
    const clientContact = normalize(body.client_contact, 160);
    const city = normalize(body.city, 120);
    const title = normalize(body.service_title || 'Solicitação de serviço', 160);
    const description = normalize(body.service_details, 4000);
    const date = normalize(body.preferred_date || 'A combinar', 100);
    const budget = normalize(body.budget_estimate || 'A combinar', 80);
    const japanesePreview = normalize(body.service_details_ja, 4000);

    if (!sessionId || !clientName || !clientContact || !city || !description || body.privacy_consent !== true) {
      return sendJson(res, 422, { status: 0, message: 'Informe nome, contato, cidade e descrição do serviço.' });
    }

    const requestedProviderId = body.professional_id ? String(body.professional_id) : null;
    const selectedProvider = requestedProviderId
      ? verifiedProviders().find(p => String(p.id) === requestedProviderId)
      : null;
    if (requestedProviderId && !selectedProvider) {
      return sendJson(res, 422, { status: 0, message: 'O prestador selecionado não possui verificação concluída.' });
    }

    const protocol = 'MAISU-' + new Date().toISOString().slice(0, 10).replace(/-/g, '') + '-' +
      crypto.randomBytes(3).toString('hex').toUpperCase();
    const requestRecord = {
      protocol,
      created_at: new Date().toISOString(),
      status: 'received_locally',
      status_label_pt: 'Registro local — ainda não enviado ao prestador',
      session_hash: crypto.createHash('sha256').update(sessionId).digest('hex'),
      client: { name: clientName, contact: clientContact, city, preferred_date: date },
      professional: selectedProvider ? { id: selectedProvider.id, name: selectedProvider.name } : null,
      matching_status: selectedProvider ? 'pending_manual_contact' : 'needs_manual_matching',
      service_details: {
        title,
        description_pt: description,
        description_ja: japanesePreview || null,
        budget_estimate: budget,
        payment_status: 'not_configured'
      }
    };

    const rows = readArray(FILES.requests);
    rows.unshift(requestRecord);
    writeArray(FILES.requests, rows);
    return sendJson(res, 201, {
      status: 1,
      protocol,
      message: 'Solicitação registrada neste protótipo local. Ela ainda não foi enviada a um prestador.',
      request: requestRecord
    });
  }

  if (pathname === '/api/service-requests' && req.method === 'GET') {
    const sessionId = normalize(searchParams.get('session_id'), 100);
    if (!sessionId) return sendJson(res, 400, { status: 0, message: 'Sessão inválida.' });
    const sessionHash = crypto.createHash('sha256').update(sessionId).digest('hex');
    const rows = readArray(FILES.requests).filter(row => row.session_hash === sessionHash);
    return sendJson(res, 200, {
      status: 1,
      total: rows.length,
      data: rows.map(row => ({
        protocol: row.protocol,
        created_at: row.created_at,
        status: row.status,
        status_label_pt: row.status_label_pt,
        client: { name: row.client.name, city: row.client.city, preferred_date: row.client.preferred_date },
        professional: row.professional || { name: 'Equipe MaisuApp — triagem manual' },
        matching_status: row.matching_status,
        service_details: row.service_details
      }))
    });
  }

  if (pathname === '/api/provider-signups' && req.method === 'POST') {
    if (isRateLimited(req, 'provider-signup', 3)) return sendJson(res, 429, { status: 0, message: 'Limite de cadastros atingido. Tente novamente mais tarde.' });
    const body = await readBody(req);
    const name = normalize(body.name, 120);
    const category = normalize(body.category, 80);
    const city = normalize(body.city, 120);
    const contact = normalize(body.contact, 160);
    const email = normalize(body.email, 160);
    const experience = normalize(body.experience, 100);
    const description = normalize(body.description, 3000);
    const price = Number(body.base_price_jpy);
    if (!name || !category || !city || !contact || !description || body.privacy_consent !== true) {
      return sendJson(res, 422, { status: 0, message: 'Preencha nome, categoria, cidade, contato, descrição e aceite o aviso de privacidade.' });
    }
    const signup = {
      id: crypto.randomUUID(),
      created_at: new Date().toISOString(),
      name,
      category,
      city,
      contact,
      email: email || null,
      experience: experience || null,
      base_price_jpy: Number.isFinite(price) && price > 0 ? Math.round(price) : null,
      description,
      status: 'pending_verification',
      verified: false,
      privacy_consent_at: new Date().toISOString()
    };
    const rows = readArray(FILES.signups);
    rows.unshift(signup);
    writeArray(FILES.signups, rows);
    return sendJson(res, 201, {
      status: 1,
      message: 'Cadastro recebido neste protótipo local. O perfil não ficará público até a verificação manual.',
      signup_id: signup.id
    });
  }

  if (pathname === '/api/admin/requests' && req.method === 'GET') {
    const rows = readArray(FILES.requests).sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));
    return sendJson(res, 200, { status: 1, data: rows });
  }

  if (pathname === '/api/admin/provider-signups' && req.method === 'GET') {
    const rows = readArray(FILES.signups).sort((a, b) => String(b.created_at).localeCompare(String(a.created_at)));
    return sendJson(res, 200, { status: 1, data: rows });
  }

  const reviewMatch = pathname.match(/^\/api\/admin\/provider-signups\/([^/]+)\/review$/);
  if (reviewMatch && req.method === 'POST') {
    const body = await readBody(req);
    const rows = readArray(FILES.signups);
    const signup = rows.find(row => row.id === reviewMatch[1]);
    if (!signup) return sendJson(res, 404, { status: 0, message: 'Cadastro não encontrado.' });
    if (body.decision === 'reject') {
      signup.status = 'rejected';
      signup.reviewed_at = new Date().toISOString();
      writeArray(FILES.signups, rows);
      return sendJson(res, 200, { status: 1, message: 'Cadastro recusado. Nenhum perfil foi publicado.' });
    }
    if (body.decision !== 'approve' || body.confirmed_identity !== true) {
      return sendJson(res, 422, { status: 0, message: 'Para aprovar, confirme a identidade e a autorização de divulgação.' });
    }
    const evidenceUrl = normalize(body.evidence_url, 500);
    let parsedEvidence;
    try { parsedEvidence = new URL(evidenceUrl); } catch { parsedEvidence = null; }
    if (!parsedEvidence || !['http:', 'https:'].includes(parsedEvidence.protocol)) {
      return sendJson(res, 422, { status: 0, message: 'Informe uma URL HTTP/HTTPS que comprove a verificação realizada.' });
    }
    const categoryMap = {
      'Elétrica / Ar-condicionado': 'eletrica',
      'Tradução / Assessoria': 'traducao',
      'Mecânica / Shaken': 'mecanica',
      'Limpeza / Mudança': 'limpeza',
      'Reformas': 'reforma',
      'Aulas': 'aulas',
      'TI': 'it',
      'Outros': 'geral'
    };
    const provider = {
      id: crypto.randomUUID(),
      name: signup.name,
      category: signup.category,
      category_pt: signup.category,
      category_id: categoryMap[signup.category] || 'geral',
      city: signup.city,
      area_coverage: [],
      languages: [],
      base_price_jpy: signup.base_price_jpy,
      rating: null,
      review_count: 0,
      bio: signup.description,
      website: null,
      verified: true,
      candidate_only: false,
      verification_status: 'verified',
      verification_evidence_url: evidenceUrl,
      verified_at: new Date().toISOString(),
      source: 'Manual review of provider signup',
      status: 'active'
    };
    const professionals = readArray(FILES.professionals);
    professionals.unshift(provider);
    writeArray(FILES.professionals, professionals);
    signup.status = 'approved';
    signup.reviewed_at = new Date().toISOString();
    signup.verification_evidence_url = evidenceUrl;
    writeArray(FILES.signups, rows);
    return sendJson(res, 200, { status: 1, message: 'Perfil aprovado e publicado no catálogo local.' });
  }

  const requestStatusMatch = pathname.match(/^\/api\/admin\/requests\/([^/]+)\/status$/);
  if (requestStatusMatch && req.method === 'POST') {
    const body = await readBody(req);
    const allowed = {
      contacted: 'Contato realizado manualmente — sem envio pelo sistema',
      closed: 'Solicitação encerrada manualmente'
    };
    if (!allowed[body.status]) return sendJson(res, 422, { status: 0, message: 'Status inválido.' });
    const rows = readArray(FILES.requests);
    const requestRow = rows.find(row => row.protocol === requestStatusMatch[1]);
    if (!requestRow) return sendJson(res, 404, { status: 0, message: 'Solicitação não encontrada.' });
    requestRow.status = body.status;
    requestRow.status_label_pt = allowed[body.status];
    requestRow.updated_at = new Date().toISOString();
    writeArray(FILES.requests, rows);
    return sendJson(res, 200, { status: 1, message: 'Status atualizado.' });
  }

  if (pathname === '/api/ai/translate' && req.method === 'POST') {
    const body = await readBody(req);
    const text = normalize(body.text, 1000);
    const key = text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[.,!?;:]/g, '').replace(/\s+/g, ' ').trim();
    if (phrasebook[key]) return sendJson(res, 200, { status: 1, translated_text: phrasebook[key], translation_type: 'phrasebook' });
    return sendJson(res, 503, {
      status: 0,
      message: 'Tradução automática não configurada. Esta versão só oferece frases prontas; não exibimos traduções inventadas.'
    });
  }

  if (pathname === '/api/ai/enhance-request' || pathname === '/api/ai/generate-ad') {
    return sendJson(res, 503, {
      status: 0,
      message: 'A integração de IA ainda não está configurada. Nenhum conteúdo será apresentado como gerado por IA.'
    });
  }

  if (pathname === '/api/stripe/status' && req.method === 'GET') {
    return sendJson(res, 200, { status: 0, mode: 'disabled_no_real_payments', message: 'Stripe não integrado; nenhum pagamento pode ser cobrado.' });
  }

  if (pathname === '/api/stripe/process-payment' && req.method === 'POST') {
    return sendJson(res, 501, { status: 0, payment_status: 'not_configured', message: 'Pagamentos desativados. Nenhum valor foi cobrado. Não envie dados de cartão.' });
  }

  if ((pathname === '/api/bot/message' || pathname === '/api/bot/orders/confirm') && req.method === 'POST') {
    const isConfirm = pathname === '/api/bot/orders/confirm';
    if (isRateLimited(req, pathname, isConfirm ? 5 : 10, 60_000)) {
      return sendJson(res, 429, { status: 0, message: 'Muitas mensagens seguidas. Aguarde um instante e tente novamente.' });
    }
    const upstreamBase = normalize(process.env.LARAVEL_API_BASE_URL, 300);
    let parsedUpstream;
    try { parsedUpstream = upstreamBase ? new URL(upstreamBase) : null; } catch { parsedUpstream = null; }
    if (!parsedUpstream || !['http:', 'https:'].includes(parsedUpstream.protocol)) {
      return sendJson(res, 503, { status: 0, message: 'Atendimento inteligente ainda não configurado.' });
    }
    const body = await readBody(req);
    try {
      const targetUrl = new URL(pathname.replace(/^\//, ''), parsedUpstream.href.replace(/\/?$/, '/'));
      const upstream = await fetch(targetUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(body),
        signal: AbortSignal.timeout(8000)
      });
      const payload = await upstream.json().catch(() => ({}));
      return sendJson(res, upstream.status, payload);
    } catch (error) {
      return sendJson(res, 502, { status: 0, message: 'O serviço de atendimento está indisponível.' });
    }
  }

  return sendJson(res, 404, { status: 0, message: 'Endpoint não encontrado.' });
}

function contentType(filePath) {
  const ext = path.extname(filePath).toLowerCase();
  return ({
    '.html': 'text/html; charset=utf-8',
    '.css': 'text/css; charset=utf-8',
    '.js': 'application/javascript; charset=utf-8',
    '.png': 'image/png',
    '.jpg': 'image/jpeg',
    '.jpeg': 'image/jpeg',
    '.svg': 'image/svg+xml',
    '.ico': 'image/x-icon',
    '.woff': 'font/woff',
    '.woff2': 'font/woff2'
  })[ext] || 'application/octet-stream';
}

const server = http.createServer(async (req, res) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
  try {
    const parsed = new URL(req.url, 'http://' + HOST + ':' + PORT);
    if (parsed.pathname.startsWith('/api/')) {
      await handleApi(req, res, parsed.pathname, parsed.searchParams);
      return;
    }
    if (req.method !== 'GET' && req.method !== 'HEAD') {
      return sendJson(res, 405, { status: 0, message: 'Método não permitido.' });
    }
    let decoded;
    try { decoded = decodeURIComponent(parsed.pathname); } catch { return sendJson(res, 400, { status: 0, message: 'URL inválida.' }); }
    const relative = decoded === '/' ? 'index.html' : decoded.replace(/^\/+/, '');
    const filePath = path.resolve(STATIC_DIR, relative);
    if (filePath !== STATIC_DIR && !filePath.startsWith(STATIC_DIR + path.sep)) {
      res.writeHead(404); return res.end('Not Found');
    }
    fs.stat(filePath, (statError, stat) => {
      if (statError || !stat.isFile()) {
        res.writeHead(404, { 'Content-Type': 'text/plain; charset=utf-8' });
        return res.end('Not Found');
      }
      res.writeHead(200, { 'Content-Type': contentType(filePath), 'Cache-Control': 'no-cache' });
      if (req.method === 'HEAD') return res.end();
      fs.createReadStream(filePath).pipe(res);
    });
  } catch (error) {
    if (!res.headersSent) sendJson(res, error.statusCode || 500, { status: 0, message: error.statusCode === 413 ? 'Arquivo ou formulário muito grande.' : 'Erro interno do servidor.' });
    else res.destroy();
  }
});

if (require.main === module) {
  server.listen(PORT, HOST, () => {
    console.log('[MaisuApp] Local MVP listening at http://' + HOST + ':' + PORT);
    console.log('[MaisuApp] Private data directory: ' + DATA_DIR);
    console.log('[MaisuApp] Verified providers available: ' + verifiedProviders().length);
  });
}

module.exports = { server, handleApi, verifiedProviders, DATA_DIR };
