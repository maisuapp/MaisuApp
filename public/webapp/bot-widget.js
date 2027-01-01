'use strict';

(() => {
  const SUPPORTED_LANGS = [
    { code: 'pt', label: 'Português (PT)' },
    { code: 'ja', label: '日本語 (JA)' },
    { code: 'en', label: 'English (EN)' },
    { code: 'es', label: 'Español (ES)' },
    { code: 'vi', label: 'Tiếng Việt (VI)' },
    { code: 'fil', label: 'Filipino (FIL)' },
    { code: 'id', label: 'Bahasa Indonesia (ID)' },
    { code: 'ne', label: 'नेपाली (NE)' },
    { code: 'zh', label: '中文 (ZH)' },
    { code: 'ko', label: '한국어 (KO)' }
  ];

  const STORAGE_CONV_KEY = 'maisuapp_bot_conversation_id';
  const STORAGE_LANG_KEY = 'maisuapp_bot_target_lang';

  let conversationId = sessionStorage.getItem(STORAGE_CONV_KEY) || '';
  let lastUserMessage = '';
  let sending = false;

  const fab = document.createElement('button');
  fab.type = 'button';
  fab.id = 'maisu-bot-fab';
  fab.className = 'bot-fab';
  fab.setAttribute('aria-expanded', 'false');
  fab.setAttribute('aria-controls', 'maisu-bot-panel');
  fab.setAttribute('aria-label', 'Abrir assistente MaisuApp');
  fab.innerHTML = '<span class="bot-fab-dot" aria-hidden="true"></span><span>Assistente MaisuApp</span>';

  const panel = document.createElement('section');
  panel.id = 'maisu-bot-panel';
  panel.className = 'bot-panel';
  panel.hidden = true;
  panel.setAttribute('aria-label', 'Assistente de atendimento MaisuApp');

  panel.innerHTML = [
    '<header class="bot-header">',
    '  <div>',
    '    <strong>Assistente MaisuApp</strong>',
    '    <small id="maisu-bot-mode" class="bot-mode">Aguardando mensagem · sem envio automático</small>',
    '  </div>',
    '  <button type="button" id="maisu-bot-close" class="bot-close" aria-label="Fechar assistente">×</button>',
    '</header>',
    '<div class="bot-controls">',
    '  <label class="bot-lang-label" for="maisu-bot-lang">Traduzir respostas para</label>',
    '  <select id="maisu-bot-lang" class="bot-lang-select"></select>',
    '</div>',
    '<div class="bot-quick-actions">',
    '  <button type="button" class="bot-chip" data-prompt="Quero solicitar um serviço no Japão. Pode me ajudar a montar o pedido?">Solicitar serviço</button>',
    '  <button type="button" class="bot-chip" data-prompt="Sou prestador de serviços no Japão e quero cadastrar meu serviço para análise.">Anunciar serviço</button>',
    '</div>',
    '<div id="maisu-bot-messages" class="bot-messages" role="log" aria-live="polite"></div>',
    '<div class="bot-transfer-actions">',
    '  <button type="button" id="maisu-bot-to-request" class="bot-transfer-btn">Usar texto no pedido</button>',
    '  <button type="button" id="maisu-bot-to-provider" class="bot-transfer-btn">Usar texto no cadastro</button>',
    '</div>',
    '<form id="maisu-bot-form" class="bot-form">',
    '  <label class="sr-only" for="maisu-bot-input">Escreva sua mensagem</label>',
    '  <textarea id="maisu-bot-input" rows="2" maxlength="4000" placeholder="Conte o serviço, cidade, prazo e orçamento..." required></textarea>',
    '  <button type="submit" id="maisu-bot-send" class="button primary">Enviar</button>',
    '</form>',
    '<p class="bot-disclaimer">Nenhum pedido ou cadastro é enviado sem sua confirmação explícita no formulário.</p>'
  ].join('\n');

  document.body.appendChild(fab);
  document.body.appendChild(panel);

  const messagesEl = document.getElementById('maisu-bot-messages');
  const langEl = document.getElementById('maisu-bot-lang');
  const modeEl = document.getElementById('maisu-bot-mode');
  const formEl = document.getElementById('maisu-bot-form');
  const inputEl = document.getElementById('maisu-bot-input');
  const sendEl = document.getElementById('maisu-bot-send');

  const savedLang = sessionStorage.getItem(STORAGE_LANG_KEY) || 'pt';
  for (const lang of SUPPORTED_LANGS) {
    const opt = document.createElement('option');
    opt.value = lang.code;
    opt.textContent = lang.label;
    if (lang.code === savedLang) opt.selected = true;
    langEl.appendChild(opt);
  }

  function addMessage(role, text, translation, metaText) {
    const item = document.createElement('div');
    item.className = 'bot-msg bot-msg-' + role;

    const body = document.createElement('p');
    body.className = 'bot-msg-text';
    body.textContent = text;
    item.appendChild(body);

    if (translation && translation.trim() && translation.trim() !== text.trim()) {
      const tr = document.createElement('p');
      tr.className = 'bot-msg-translation';
      const label = document.createElement('strong');
      label.textContent = 'Tradução (' + langEl.value.toUpperCase() + '): ';
      tr.appendChild(label);
      tr.appendChild(document.createTextNode(translation.trim()));
      item.appendChild(tr);
    }

    if (metaText) {
      const meta = document.createElement('small');
      meta.className = 'bot-msg-meta';
      meta.textContent = metaText;
      item.appendChild(meta);
    }

    messagesEl.appendChild(item);
    messagesEl.scrollTop = messagesEl.scrollHeight;
  }

  addMessage(
    'bot',
    'Olá! Posso ajudar você a preparar um pedido de serviço ou organizar seu cadastro de prestador no Japão. Escolha um atalho acima ou descreva o que precisa.',
    null,
    'Assistente local'
  );

  function setOpen(open) {
    panel.hidden = !open;
    fab.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) inputEl.focus();
  }

  function transferToField(sectionId, fieldId) {
    const draft = (inputEl.value.trim() || lastUserMessage).trim();
    const target = document.getElementById(fieldId);
    if (target && draft) {
      target.value = draft;
      target.dispatchEvent(new Event('input', { bubbles: true }));
    }
    setOpen(false);
    const section = document.getElementById(sectionId);
    if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
    if (target) setTimeout(() => target.focus(), 250);
  }

  fab.addEventListener('click', () => setOpen(panel.hidden));
  document.getElementById('maisu-bot-close').addEventListener('click', () => setOpen(false));
  langEl.addEventListener('change', () => sessionStorage.setItem(STORAGE_LANG_KEY, langEl.value));
  document.getElementById('maisu-bot-to-request').addEventListener('click', () => transferToField('solicitar', 'request-details'));
  document.getElementById('maisu-bot-to-provider').addEventListener('click', () => transferToField('prestador', 'provider-description'));

  panel.querySelectorAll('.bot-chip').forEach(btn => {
    btn.addEventListener('click', () => {
      inputEl.value = btn.getAttribute('data-prompt') || '';
      inputEl.focus();
    });
  });

  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !panel.hidden) setOpen(false);
  });

  formEl.addEventListener('submit', async event => {
    event.preventDefault();
    if (sending) return;
    const message = inputEl.value.trim();
    if (!message) return;

    lastUserMessage = message;
    addMessage('user', message);
    inputEl.value = '';
    sending = true;
    sendEl.disabled = true;
    modeEl.textContent = 'Consultando assistente...';

    try {
      const payload = {
        message,
        target_lang: langEl.value || 'pt'
      };
      if (conversationId) payload.conversation_id = conversationId;

      const response = await fetch('/api/bot/message', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload)
      });

      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        const errorMsg = data.message || (response.status === 503 || response.status === 404
          ? 'O assistente inteligente ainda não está configurado neste ambiente. Use os botões acima para copiar seu texto direto para o formulário.'
          : 'Não foi possível obter resposta agora. Tente novamente ou use o formulário manual.');
        modeEl.textContent = 'Assistente indisponível · use o formulário';
        addMessage('notice', errorMsg);
        return;
      }

      if (data.conversation_id) {
        conversationId = String(data.conversation_id);
        sessionStorage.setItem(STORAGE_CONV_KEY, conversationId);
      }

      const isGemini = data.mode === 'gemini';
      modeEl.textContent = isGemini
        ? 'IA conectada (Gemini)'
        : 'Modo básico (fallback)';
      addMessage(
        'bot',
        data.reply || 'Não recebi texto de resposta.',
        data.translation || null,
        isGemini ? 'Gemini · confira antes de enviar' : 'Fallback · configure GEMINI_API_KEY'
      );
    } catch {
      modeEl.textContent = 'Sem conexão com o assistente';
      addMessage(
        'notice',
        'Não foi possível conectar ao serviço de atendimento neste ambiente. Você pode copiar seu texto diretamente para o formulário de solicitação ou cadastro.'
      );
    } finally {
      sending = false;
      sendEl.disabled = false;
      inputEl.focus();
    }
  });
})();
