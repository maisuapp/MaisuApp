const test = require('node:test');
const assert = require('node:assert/strict');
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
    for (const asset of ['/app.js', '/style.css', '/assets/images/maisuapp-icon.png', '/assets/images/maisuapp-logo.png']) {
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
    assert.equal((await fetch(base + '/admin.html', { headers: { Connection: 'close' } })).status, 200);
  } finally {
    server.closeAllConnections();
    await new Promise(resolve => server.close(resolve));
    fs.rmSync(tempData, { recursive: true, force: true });
  }
});
