const test = require('node:test');
const assert = require('node:assert/strict');
const http = require('node:http');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');

const tempData = fs.mkdtempSync(path.join(os.tmpdir(), 'maisuapp-local-test-'));
process.env.MAISU_DATA_DIR = tempData;
const { server } = require('../server');

test('local MVP protects data and keeps unverified signups out of the public directory', async () => {
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const address = server.address();
  const base = 'http://127.0.0.1:' + address.port;

  async function call(route, method = 'GET', body) {
    const response = await fetch(base + route, {
      method,
      headers: body ? { 'Content-Type': 'application/json', Connection: 'close' } : { Connection: 'close' },
      body: body ? JSON.stringify(body) : undefined
    });
    let data = {};
    try { data = await response.json(); } catch {}
    return { response, data };
  }

  try {
    const home = await fetch(base + '/', { headers: { Connection: 'close' } });
    assert.equal(home.status, 200);
    assert.match(await home.text(), /Conectando pessoas e serviços no Japão/);
    for (const asset of ['/app.js', '/bot-widget.js', '/style.css', '/assets/images/maisuapp-icon.png', '/assets/images/maisuapp-logo.png']) {
      assert.equal((await fetch(base + asset, { headers: { Connection: 'close' } })).status, 200, asset);
    }

    const health = await call('/api/health');
    assert.equal(health.data.mode, 'local_prototype');
    assert.equal((await call('/api/professionals')).data.total, 0);

    assert.equal((await fetch(base + '/data/professionals.json', { headers: { Connection: 'close' } })).status, 404);
    assert.notEqual((await fetch(base + '/%2e%2e/storage/app/maisuapp-local/professionals.json', { headers: { Connection: 'close' } })).status, 200);

    const session = 'test-' + crypto.randomUUID();
    const request = await call('/api/service-requests', 'POST', {
      session_id: session, client_name: 'Cliente de teste', client_contact: '09000000000',
      city: 'Izumo, Shimane', service_title: 'Limpeza',
      service_details: 'Teste automatizado do fluxo.', privacy_consent: true
    });
    assert.equal(request.response.status, 201);
    const history = await call('/api/service-requests?session_id=' + encodeURIComponent(session));
    assert.equal(history.data.total, 1);
    assert.equal(history.data.data[0].session_hash, undefined);
    assert.equal((await call('/api/service-requests?session_id=another-session')).data.total, 0);

    const invalidConsent = await call('/api/service-requests', 'POST', {
      session_id: session, client_name: 'Teste', client_contact: '09000000000',
      city: 'Izumo', service_details: 'Sem consentimento.', privacy_consent: false
    });
    assert.equal(invalidConsent.response.status, 422);

    const signup = await call('/api/provider-signups', 'POST', {
      name: 'Prestador de teste', category: 'TI', city: 'Izumo, Shimane',
      contact: '09000000000', description: 'Cadastro de teste automatizado.',
      privacy_consent: true
    });
    assert.equal(signup.response.status, 201);
    assert.equal((await call('/api/admin/provider-signups')).data.data.length, 1);

    const beforeReview = await call('/api/professionals');
    assert.equal(beforeReview.data.total, 0);

    const invalidApproval = await call('/api/admin/provider-signups/' + signup.data.signup_id + '/review', 'POST', {
      decision: 'approve', confirmed_identity: true, evidence_url: ''
    });
    assert.equal(invalidApproval.response.status, 422);

    const approved = await call('/api/admin/provider-signups/' + signup.data.signup_id + '/review', 'POST', {
      decision: 'approve', confirmed_identity: true, evidence_url: 'https://example.com/verification-evidence'
    });
    assert.equal(approved.response.status, 200);
    const publicDirectory = await call('/api/professionals');
    assert.equal(publicDirectory.data.total, 1);
    assert.equal(publicDirectory.data.data[0].verified, true);

    assert.equal((await call('/api/ai/translate', 'POST', { text: 'Bom dia' })).response.status, 200);
    assert.equal((await call('/api/ai/translate', 'POST', { text: 'Tradução não cadastrada' })).response.status, 503);
    assert.equal((await call('/api/stripe/process-payment', 'POST', { card_number: '4242424242424242' })).response.status, 501);
    assert.equal((await call('/api/bot/message', 'POST', { message: 'Oi' })).response.status, 503);
    assert.equal((await call('/api/bot/orders/confirm', 'POST', { service_category: 'TI', description: 'Teste', privacy_consent: true })).response.status, 503);

    const mockUpstream = http.createServer(async (req, res) => {
      const chunks = [];
      for await (const chunk of req) chunks.push(chunk);
      const parsed = JSON.parse(Buffer.concat(chunks).toString('utf8') || '{}');
      res.writeHead(req.url === '/api/bot/orders/confirm' ? 201 : 200, { 'Content-Type': 'application/json' });
      res.end(JSON.stringify({
        ok: true,
        path: req.url,
        reply: 'Mock reply: ' + (parsed.message || ''),
        conversation_id: 'conv-mock-1',
        mode: 'fallback'
      }));
    });
    await new Promise(resolve => mockUpstream.listen(0, '127.0.0.1', resolve));
    const prevUpstream = process.env.LARAVEL_API_BASE_URL;
    process.env.LARAVEL_API_BASE_URL = 'http://127.0.0.1:' + mockUpstream.address().port;
    try {
      const botRes = await call('/api/bot/message', 'POST', { message: 'Preciso de tradutor em Nagoya', target_lang: 'ja' });
      assert.equal(botRes.response.status, 200);
      assert.equal(botRes.data.path, '/api/bot/message');
      assert.equal(botRes.data.conversation_id, 'conv-mock-1');

      const confirmRes = await call('/api/bot/orders/confirm', 'POST', {
        service_category: 'Tradução', description: 'Acompanhamento em prefeitura.', privacy_consent: true
      });
      assert.equal(confirmRes.response.status, 201);
      assert.equal(confirmRes.data.path, '/api/bot/orders/confirm');
    } finally {
      if (prevUpstream === undefined) delete process.env.LARAVEL_API_BASE_URL;
      else process.env.LARAVEL_API_BASE_URL = prevUpstream;
      mockUpstream.closeAllConnections();
      await new Promise(resolve => mockUpstream.close(resolve));
    }

    assert.equal((await fetch(base + '/admin.html', { headers: { Connection: 'close' } })).status, 200);
  } finally {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
    fs.rmSync(tempData, { recursive: true, force: true });
  }
});
