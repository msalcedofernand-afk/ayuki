/*
 * pedido.js · Ayuki · pedido de delivery en línea
 * ---------------------------------------------------------------------------
 * Depende de request-id.js (window.AyukiRequest) y, opcionalmente, de
 * horario.js (window.AyukiHours). Contrato con la API (sin cambios):
 *    éxito  { success:true, id, total, email_notified, message }
 *    error  { success:false, error }
 * Novedades respecto a la versión anterior:
 *  - request_id administrado en el navegador (ver request-id.js): se reutiliza
 *    al reintentar con una copia exacta; no cambia mientras el resultado sea incierto.
 *  - reintentos automáticos (red caída, tiempo agotado, 5xx) con el mismo id.
 *  - el código del pedido NUNCA se oculta: si el correo falla se muestra igual
 *    y se conserva en sessionStorage hasta que la persona inicie otro pedido.
 *  - compra mínima visible en vivo, estado del horario y mensajes accesibles.
 * ---------------------------------------------------------------------------
 */
(() => {
  'use strict';

  const form = document.getElementById('order-form');
  if (!form) return;

  const R = window.AyukiRequest;
  const H = window.AyukiHours || null;
  const $ = id => document.getElementById(id);
  const alertBox = $('order-alert');

  if (!R) {
    alertBox.textContent = 'No se pudo cargar un componente de la página. Recárgala o haz tu pedido por WhatsApp.';
    alertBox.className = 'rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900';
    return;
  }

  const quantities = [...document.querySelectorAll('.quantity')];
  const steppers = [...document.querySelectorAll('.qty-step')];
  const zone = $('zone');
  const submitButton = $('submit');
  const retryButton = $('retry-order');
  const statusBox = $('order-status');
  const minBox = $('min-status');
  const liveBox = $('summary-live');
  const pageLive = $('page-live');
  const resultBox = $('result');
  const pendingBox = $('pending-notice');
  const requestField = form.elements.request_id;
  const csrfField = form.elements.csrf_token;
  const SUBMIT_LABEL = submitButton.textContent.trim();
  const autoRetry = form.dataset.autoRetry !== '0';
  const maxAttempts = Math.max(1, Number(form.dataset.maxAttempts || 3));
  const IGNORED_FIELDS = ['csrf_token', 'request_id'];
  const RECEIPT_KEY = 'ayuki:order:receipt';
  const RECEIPT_TTL_MS = 12 * 60 * 60 * 1000;
  const store = R.createStore(safeStorage(), 'ayuki:order:intent');
  let busy = false;

  // Copia exacta del envío: los campos quedan bloqueados hasta resolverlo.
  function lockFields(on) {
    for (const field of form.querySelectorAll('input:not([type="hidden"]), select, textarea, .qty-step')) {
      if (on) {
        if (!field.hasAttribute('data-before-attempt-disabled')) field.dataset.beforeAttemptDisabled = field.disabled ? '1' : '0';
        field.disabled = true;
      } else if (field.hasAttribute('data-before-attempt-disabled')) {
        field.disabled = field.dataset.beforeAttemptDisabled === '1';
        delete field.dataset.beforeAttemptDisabled;
      }
    }
  }
  function restoreAttempt(entry) {
    if (!entry || !Array.isArray(entry.payload)) return false;
    for (const [name, value] of entry.payload) {
      const field = form.elements.namedItem(name);
      if (field && 'value' in field) field.value = value;
    }
    requestField.value = entry.id;
    const items = entry.payload.find(p => p[0] === 'items');
    if (items) {
      try {
        const saved = JSON.parse(items[1]);
        quantities.forEach(input => { input.value = String((saved.find(item => Number(item.dish_id) === Number(input.dataset.id)) || {}).quantity || 0); });
      } catch (e) { return false; }
    }
    return true;
  }
  function restorePending() {
    const entry = R.pending(store);
    if (!entry) return;
    const recovered = restoreAttempt(entry);
    if (pendingBox) pendingBox.hidden = false;
    lockFields(true);
    if (!recovered) {
      submitButton.disabled = true;
      retryButton.hidden = true;
      showAlert('Hay un envío anterior cuyo contenido no podemos recuperar. No enviaremos otra solicitud con una clave nueva. Confirma con el local si quedó registrado antes de continuar.');
    } else {
      retryButton.hidden = false;
    }
  }

  /* ------------------------------ utilidades ------------------------------ */
  function safeStorage() {
    try { return window.sessionStorage; } catch (e) { return null; }
  }
  const cents = value => Math.round(Number(value) * 100);
  const money = c => 'S/ ' + (c / 100).toFixed(2);
  const clampQty = value => Math.max(0, Math.min(50, Math.floor(Number(value) || 0)));

  function el(tag, props, ...children) {
    const node = document.createElement(tag);
    Object.entries(props || {}).forEach(([key, value]) => {
      if (value === false || value === null || value === undefined) return;
      if (key === 'class') node.className = value;
      else node.setAttribute(key, value === true ? '' : value);
    });
    children.flat().forEach(child => {
      if (child === null || child === undefined || child === false) return;
      node.append(child.nodeType ? child : document.createTextNode(String(child)));
    });
    return node;
  }

  function announce(text) {
    if (!pageLive) return;
    pageLive.textContent = '';
    window.setTimeout(() => { pageLive.textContent = text; }, 60);
  }

  /* ------------------------ totales y compra mínima ------------------------ */
  function readState() {
    const subtotal = quantities.reduce((sum, input) => sum + clampQty(input.value) * cents(input.dataset.price), 0);
    const hasZone = Boolean(zone.value);
    const option = zone.selectedOptions[0];
    const fee = hasZone ? cents(option.dataset.fee || 0) : 0;
    const minimum = hasZone ? cents(option.dataset.minimum || 0) : 0;
    const minutes = hasZone ? (option.dataset.minutes || '') : '';
    return { subtotal, fee, total: subtotal + fee, minimum, minutes, hasZone, missing: Math.max(0, minimum - subtotal) };
  }

  function describeMinimum(state) {
    if (!state.hasZone) return { level: 'none', text: 'Elige tu zona para ver el costo de envío y la compra mínima.' };
    if (!state.minimum) return { level: 'ok', text: 'Esta zona no tiene compra mínima.' };
    if (state.missing > 0) {
      return { level: 'missing', text: `Compra mínima de la zona: ${money(state.minimum)} en productos (sin envío). Te faltan ${money(state.missing)}.` };
    }
    return { level: 'ok', text: `Compra mínima de la zona (${money(state.minimum)}) alcanzada.` };
  }

  const MIN_BASE = 'rounded-lg border px-3 py-2 text-xs sm:text-sm leading-5 ';
  const MIN_LEVEL = {
    none: 'border-black/10 bg-white text-neutral-800',
    missing: 'border-amber-400 bg-amber-50 text-amber-950',
    ok: 'border-emerald-400 bg-emerald-50 text-emerald-950'
  };
  let liveTimer = null;
  let lastLive = null;

  function render(announceChange = true) {
    const s = readState();
    $('sum-subtotal').textContent = money(s.subtotal);
    $('sum-fee').textContent = s.hasZone ? money(s.fee) : 'Selecciona tu zona';
    $('sum-total').textContent = money(s.total);
    const showTime = s.hasZone && Boolean(s.minutes);
    $('sum-time-label').hidden = !showTime;
    $('sum-time').hidden = !showTime;
    if (showTime) $('sum-time').textContent = `${s.minutes} min`;

    const d = describeMinimum(s);
    if (minBox.textContent !== d.text) minBox.textContent = d.text;
    minBox.dataset.state = d.level;
    minBox.className = MIN_BASE + MIN_LEVEL[d.level];

    const spoken = `Total ${money(s.total)}. ${d.text}`;
    if (!announceChange) { lastLive = spoken; return; }
    window.clearTimeout(liveTimer);
    liveTimer = window.setTimeout(() => {
      if (spoken !== lastLive) { lastLive = spoken; liveBox.textContent = spoken; }
    }, 700);
  }

  steppers.forEach(btn => {
    btn.addEventListener('click', () => {
      const input = document.getElementById(btn.dataset.target);
      if (!input) return;
      input.value = String(clampQty(Number(input.value || 0) + Number(btn.dataset.step || 0)));
      render();
    });
  });
  form.addEventListener('input', event => { if (event.target.matches && event.target.matches('.quantity')) render(); });
  zone.addEventListener('change', () => render());

  /* ------------------------------- horario -------------------------------- */
  const hoursInfo = $('hours-info');
  const hoursStatus = $('hours-status');
  const hoursWarning = $('hours-warning');
  let parsedHours;

  function renderHours() {
    if (!hoursInfo || !hoursStatus || !H) return;
    if (parsedHours === undefined) parsedHours = H.parse(hoursInfo.dataset.hours || '');
    if (!parsedHours) return; // no se entiende el texto: se muestra solo el horario publicado
    const status = H.status(parsedHours, H.nowInZone(hoursInfo.dataset.tz || 'America/Lima'));
    hoursStatus.textContent = H.describe(status) + (status.open ? ' (según el horario publicado).' : '.');
    hoursStatus.className = 'mt-1 font-semibold ' + (status.open ? 'text-emerald-800' : 'text-amber-900');
    hoursStatus.hidden = false;
    if (hoursWarning) {
      hoursWarning.hidden = status.open;
      hoursWarning.textContent = status.open ? '' : 'Estás fuera del horario publicado. Si envías el pedido ahora, el equipo lo confirmará según su disponibilidad.';
    }
  }

  /* ------------------------- mensajes y estado de envío ------------------------- */
  function clearAlert() {
    alertBox.textContent = '';
    alertBox.className = '';
  }
  function showAlert(text, focusTarget) {
    alertBox.textContent = text;
    alertBox.className = 'rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm leading-6 text-red-900';
    const target = focusTarget === undefined ? alertBox : focusTarget;
    if (target && target.focus) target.focus();
  }
  function setStatus(text) { statusBox.textContent = text; }
  function setBusy(on) {
    busy = on;
    submitButton.disabled = on;
    submitButton.setAttribute('aria-busy', on ? 'true' : 'false');
    submitButton.textContent = on ? 'Enviando…' : SUBMIT_LABEL;
    if (on) retryButton.hidden = true;
  }

  /* ------------------------------- constancia ------------------------------- */
  function loadReceipt() {
    try {
      const raw = window.sessionStorage.getItem(RECEIPT_KEY);
      const data = raw ? JSON.parse(raw) : null;
      if (data && data.id && Date.now() - Number(data.ts || 0) < RECEIPT_TTL_MS) return data;
    } catch (e) { /* sin almacenamiento */ }
    return null;
  }
  function saveReceipt(receipt) {
    try { window.sessionStorage.setItem(RECEIPT_KEY, JSON.stringify(receipt)); } catch (e) { /* sin almacenamiento */ }
  }
  function clearReceipt() {
    try { window.sessionStorage.removeItem(RECEIPT_KEY); } catch (e) { /* sin almacenamiento */ }
  }

  function emailNote(receipt) {
    if (receipt.emailNotified === true) {
      return { tone: 'ok', text: receipt.emailGiven ? 'Te enviamos la constancia a tu correo.' : 'Se envió una constancia por correo.' };
    }
    if (receipt.emailNotified === false) {
      return receipt.emailGiven
        ? { tone: 'warn', text: 'No pudimos enviar la constancia a tu correo, pero tu pedido sí quedó registrado. Guarda este código.' }
        : { tone: 'info', text: 'No indicaste correo, por eso no hay constancia por correo. Guarda este código.' };
    }
    return null;
  }

  async function copyCode(code, codeNode, button) {
    let copied = false;
    try {
      if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(code); copied = true; }
    } catch (e) { copied = false; }
    if (!copied) {
      try {
        const selection = window.getSelection();
        selection.removeAllRanges();
        const range = document.createRange();
        range.selectNodeContents(codeNode);
        selection.addRange(range);
        copied = document.execCommand('copy');
      } catch (e) { copied = false; }
    }
    announce(copied ? 'Código copiado.' : 'El código quedó seleccionado: cópialo manualmente.');
    button.textContent = copied ? 'Código copiado' : 'Código seleccionado';
    window.setTimeout(() => { button.textContent = 'Copiar código'; }, 2500);
  }

  function showReceipt(receipt, moveFocus) {
    const note = emailNote(receipt);
    const toneClass = { ok: 'border-emerald-400 bg-emerald-50 text-emerald-950', warn: 'border-amber-400 bg-amber-50 text-amber-950', info: 'border-black/10 bg-[#faf7ef] text-neutral-800' };
    const codeNode = el('strong', { id: 'receipt-code', class: 'serif text-3xl font-bold tracking-wide' }, receipt.id || 'no recibido');
    const copyButton = el('button', { type: 'button', class: 'min-h-[44px] rounded-md border border-[#201b1a] px-3 text-xs font-bold hover:bg-[#201b1a]/5' }, 'Copiar código');
    copyButton.addEventListener('click', () => copyCode(receipt.id, codeNode, copyButton));

    const again = el('button', { type: 'button', id: 'again', class: 'min-h-[48px] rounded-md bg-[#bd4944] px-5 text-sm font-bold text-white hover:bg-[#aa3837]' }, 'Hacer otro pedido');
    again.addEventListener('click', startAnother);
    const wa = resultBox.dataset.wa;

    const nodes = [
      el('h2', { id: 'result-title', class: 'serif text-3xl font-semibold' }, 'Pedido recibido'),
      el('p', { class: 'mt-2 inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-bold uppercase tracking-wider text-amber-950' }, 'Pago pendiente · contra entrega'),
      el('dl', { class: 'mt-4 grid grid-cols-1 gap-y-1 sm:grid-cols-[auto_1fr] sm:items-center sm:gap-x-4 sm:gap-y-2' },
        el('dt', { class: 'mt-3 text-xs font-bold uppercase tracking-wider text-[#a43f3a] first:mt-0 sm:mt-0' }, 'Código de pedido'),
        el('dd', { class: 'flex flex-wrap items-center gap-3' }, codeNode, copyButton),
        receipt.total !== null ? el('dt', { class: 'mt-3 text-xs font-bold uppercase tracking-wider text-[#a43f3a] first:mt-0 sm:mt-0' }, 'Total registrado') : null,
        receipt.total !== null ? el('dd', { class: 'text-lg font-bold' }, 'S/ ' + Number(receipt.total).toFixed(2)) : null),
      receipt.message ? el('p', { class: 'mt-4' }, receipt.message) : null,
      receipt.id ? null : el('p', { class: 'mt-4 rounded-lg border border-amber-400 bg-amber-50 px-4 py-3 text-amber-950' }, 'El servidor no devolvió un código para tu pedido. Confírmalo por WhatsApp antes de darlo por registrado.'),
      note ? el('p', { class: 'mt-4 rounded-lg border px-4 py-3 ' + toneClass[note.tone] }, note.text) : null,
      el('p', { class: 'mt-4' }, 'Tu pedido queda pendiente de confirmación del equipo. Pago pendiente: coordina el pago contra entrega con el equipo. Guarda este código para consultar tu pedido.'),
      el('div', { class: 'mt-5 flex flex-wrap items-center gap-x-6 gap-y-3' },
        again,
        wa ? el('a', { class: 'inline-flex min-h-[44px] items-center text-sm font-semibold underline', href: wa, target: '_blank', rel: 'noopener' }, 'Consultar por WhatsApp', el('span', { class: 'sr-only' }, ' (se abre en otra pestaña)')) : null)
    ];
    resultBox.replaceChildren(...nodes.filter(Boolean));
    form.hidden = true;
    if (pendingBox) pendingBox.hidden = true;
    resultBox.hidden = false;
    if (moveFocus) resultBox.focus();
  }

  function startAnother() {
    if (form.dataset.serviceEnabled === '0') { window.location.reload(); return; }
    clearReceipt();
    R.complete(store);
    resultBox.hidden = true;
    resultBox.replaceChildren();
    lockFields(false);
    form.reset();
    quantities.forEach(input => { input.value = '0'; });
    requestField.value = R.newRequestId();
    clearAlert();
    setStatus('');
    retryButton.hidden = true;
    form.hidden = false;
    render(false);
    window.scrollTo({ top: 0 });
    const main = $('contenido');
    if (main) main.focus();
  }

  /* --------------------------- envío con reintentos --------------------------- */
  function collectItems() {
    return quantities
      .filter(input => clampQty(input.value) > 0)
      .map(input => ({ dish_id: Number(input.dataset.id), quantity: clampQty(input.value) }));
  }
  function buildBody(items) {
    const body = new FormData(form);
    body.set('items', JSON.stringify(items));
    return body;
  }

  // Si la sesión venció, el token CSRF de la página ya no sirve: se pide la misma página y se toma el token vigente.
  async function refreshCsrf() {
    try {
      const response = await fetch(window.location.pathname + window.location.search, {
        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' }
      });
      if (!response.ok) return false;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const fresh = doc.querySelector('#order-form input[name="csrf_token"]');
      if (fresh && fresh.value && csrfField && fresh.value !== csrfField.value) {
        csrfField.value = fresh.value;
        return true;
      }
    } catch (e) { /* sin red: no se pudo renovar */ }
    return false;
  }

  function onSuccess(receipt, emailGiven) {
    R.complete(store);
    receipt.emailGiven = emailGiven;
    receipt.ts = Date.now();
    saveReceipt(receipt);
    showReceipt(receipt, true);
  }

  function onFailure(result) {
    const info = R.describeFailure(result, 'pedido');
    if (info.rotateKey) {
      R.rotate(store);
      requestField.value = R.newRequestId();
    } else if (info.retryable || result.uncertain) {
      R.markFailed(store);
    } else {
      R.reject(store);
    }
    const unresolved = R.pending(store);
    if (unresolved) { restoreAttempt(unresolved); lockFields(true); if (pendingBox) pendingBox.hidden = false; }
    else { lockFields(false); if (pendingBox) pendingBox.hidden = true; }
    if (info.retryable) {
      showAlert(info.text, null);
      retryButton.hidden = false;
      retryButton.focus();
    } else {
      showAlert(info.text);
    }
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy) return;
    if (form.dataset.serviceEnabled === '0' && !R.pending(store)) { showAlert('Este servicio está pausado. Consulta disponibilidad por WhatsApp.'); return; }
    clearAlert();
    retryButton.hidden = true;

    const items = collectItems();
    if (!R.pending(store) && !items.length) {
      showAlert('Agrega al menos un producto a tu carrito antes de enviar el pedido.', quantities[0]);
      return;
    }
    const state = readState();
    if (!R.pending(store) && state.minimum > 0 && state.subtotal < state.minimum) {
      showAlert(`Tu carrito no alcanza la compra mínima de la zona (${money(state.minimum)} en productos, sin envío). Te faltan ${money(state.missing)}.`, minBox);
      return;
    }

    const emailGiven = Boolean((form.elements.email.value || '').trim());
    const entries = [...buildBody(items).entries()];
    const sig = R.signature(entries, IGNORED_FIELDS);
    const intent = R.prepare({ store, signature: sig, initialId: requestField.value, entries });
    if (intent.blocked) { restorePending(); return; }
    requestField.value = intent.id;
    restoreAttempt({ id: intent.id, payload: intent.payload });
    lockFields(true);

    setBusy(true);
    setStatus(intent.reused ? 'Reenviando tu pedido con el mismo identificador…' : 'Enviando tu pedido…');
    const result = await R.submit({
      url: 'api.php?action=add_order',
      buildBody: () => { const body = new FormData(); intent.payload.forEach(p => body.append(...p)); body.set('request_id', intent.id); body.set('csrf_token', csrfField.value); return body; },
      maxAttempts: autoRetry ? maxAttempts : 1,
      timeoutMs: 15000,
      refreshToken: refreshCsrf,
      onAttempt: (n, max, last) => {
        if (n > 1 && last) setStatus(`${R.describeFailure(last, 'pedido').short} Reintentando automáticamente (intento ${n} de ${max})…`);
      }
    });
    setStatus('');
    setBusy(false);
    if (result.ok) onSuccess(R.normalizeSuccess(result.data), emailGiven);
    else onFailure(result);
  });

  retryButton.addEventListener('click', () => submitButton.click());

  /* --------------------------------- arranque --------------------------------- */
  render(false);
  renderHours();
  window.setInterval(renderHours, 60000);

  const saved = loadReceipt();
  if (saved || R.pending(store)) document.getElementById('order-flow').hidden = false;
  if (saved) {
    showReceipt(saved, false);
  } else if (R.pending(store)) {
    restorePending();
    render(false);
    lockFields(true);
  }
})();
