/*
 * reservar.js · Ayuki · solicitud de reserva presencial
 * ---------------------------------------------------------------------------
 * Antes este código era un <script> en línea dentro de reservar.php. Depende de
 * request-id.js (window.AyukiRequest) y, opcionalmente, de horario.js.
 * Contrato con la API (sin cambios):
 *    éxito  { success:true, id, total?, email_notified?, message }
 *    error  { success:false, error }
 * Qué hace:
 *  - request_id administrado en el navegador y reintentos automáticos con el
 *    mismo id (ver request-id.js).
 *  - la confirmación dice claramente que la reserva está PENDIENTE: solo queda
 *    confirmada cuando el restaurante contacte a la persona.
 *  - el código de reserva NUNCA se oculta, aunque falle el correo.
 *  - avisa si la fecha y hora ya pasaron (bloquea) o caen fuera del horario
 *    publicado (solo avisa: el servidor decide).
 * ---------------------------------------------------------------------------
 */
(() => {
  'use strict';

  const form = document.getElementById('reservation-form');
  if (!form) return;

  const R = window.AyukiRequest;
  const H = window.AyukiHours || null;
  const $ = id => document.getElementById(id);
  const alertBox = $('reservation-alert');

  if (!R) {
    alertBox.textContent = 'No se pudo cargar un componente de la página. Recárgala o escríbenos por WhatsApp.';
    alertBox.className = 'rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900';
    return;
  }

  const submitButton = $('reservation-submit');
  const retryButton = $('retry-reservation');
  const statusBox = $('reservation-status');
  const slotHint = $('slot-hint');
  const receiptBox = $('reservation-receipt');
  const pendingBox = $('pending-notice');
  const pageLive = $('page-live');
  const hoursInfo = $('hours-info');
  const hoursStatus = $('hours-status');
  const requestField = form.elements.request_id;
  const csrfField = form.elements.csrf_token;
  const dateInput = form.elements.date;
  const timeInput = form.elements.time;
  const SUBMIT_LABEL = submitButton.textContent.trim();
  const autoRetry = form.dataset.autoRetry !== '0';
  const maxAttempts = Math.max(1, Number(form.dataset.maxAttempts || 3));
  const IGNORED_FIELDS = ['csrf_token', 'request_id'];
  const RECEIPT_KEY = 'ayuki:reservation:receipt';
  const RECEIPT_TTL_MS = 12 * 60 * 60 * 1000;
  const timeZone = (hoursInfo && hoursInfo.dataset.tz) || 'America/Lima';
  const store = R.createStore(safeStorage(), 'ayuki:reservation:intent');
  let busy = false;
  let parsedHours;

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

  function safeStorage() {
    try { return window.sessionStorage; } catch (e) { return null; }
  }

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

  /* --------------------------- fecha, hora y horario --------------------------- */
  function syncDateBounds() {
    // La fecha mínima se calcula en la zona horaria del negocio, no en la del servidor ni la del dispositivo.
    if (!H) return;
    dateInput.min = H.nowInZone(timeZone).ymd;
  }

  function hoursModel() {
    if (parsedHours === undefined) parsedHours = (H && hoursInfo) ? H.parse(hoursInfo.dataset.hours || '') : null;
    return parsedHours;
  }

  function evaluateSlot() {
    const ymd = dateInput.value;
    const hhmm = timeInput.value;
    if (!H || !ymd || !hhmm) return { level: 'none' };
    const now = H.nowInZone(timeZone);
    if (ymd < now.ymd || (ymd === now.ymd && hhmm <= now.hhmm)) {
      return { level: 'past', text: 'La fecha y la hora elegidas ya pasaron. Elige una hora posterior a la actual.' };
    }
    const cfg = hoursInfo ? JSON.parse(hoursInfo.dataset.schedule || 'null') : null;
    if (cfg) {
      const day = cfg.days[['sun','mon','tue','wed','thu','fri','sat'][H.dayOfWeek(ymd)]];
      const minutes = value => Number(value.slice(0,2))*60 + Number(value.slice(3,5));
      if (!day || minutes(hhmm) < minutes(day.open) || minutes(hhmm)+120 > minutes(day.close)) {
        return { level: 'outside', text: day ? `Elige una hora entre ${day.open} y ${day.close} que permita completar los 120 minutos de la reserva.` : 'El local no recibe reservas ese día. Elige otro día.' };
      }
      const delta = (Date.parse(ymd+'T'+hhmm+':00Z')-Date.parse(now.ymd+'T'+now.hhmm+':00Z'))/60000;
      if (delta < cfg.lead_minutes) return { level: 'outside', text: `Elige una hora con al menos ${cfg.lead_minutes} minutos de antelación.` };
    }
    return { level: 'ok' };
  }

  const HINT_BASE = 'rounded-lg border px-3 py-2 text-xs sm:text-sm leading-5 ';
  const HINT_LEVEL = {
    past: 'border-red-300 bg-red-50 text-red-900',
    outside: 'border-amber-400 bg-amber-50 text-amber-950'
  };
  function renderSlot() {
    const slot = evaluateSlot();
    if (slot.level === 'past' || slot.level === 'outside') {
      slotHint.textContent = slot.text;
      slotHint.className = HINT_BASE + HINT_LEVEL[slot.level];
      slotHint.hidden = false;
    } else {
      slotHint.hidden = true;
      slotHint.textContent = '';
    }
    return slot;
  }

  function renderHoursStatus() {
    const model = hoursModel();
    if (!H || !model || !hoursStatus) return;
    const status = H.status(model, H.nowInZone(timeZone));
    hoursStatus.textContent = H.describe(status) + (status.open ? ' (según el horario publicado).' : '.');
    hoursStatus.className = 'mt-1 font-semibold ' + (status.open ? 'text-emerald-800' : 'text-amber-900');
    hoursStatus.hidden = false;
  }

  dateInput.addEventListener('input', renderSlot);
  dateInput.addEventListener('change', renderSlot);
  timeInput.addEventListener('input', renderSlot);
  timeInput.addEventListener('change', renderSlot);

  /* ------------------------------ mensajes de estado ------------------------------ */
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

  /* --------------------------------- constancia --------------------------------- */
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
      return { tone: 'ok', text: receipt.emailGiven ? 'Te enviamos una constancia de tu solicitud a tu correo.' : 'Se envió una constancia por correo.' };
    }
    if (receipt.emailNotified === false) {
      return receipt.emailGiven
        ? { tone: 'warn', text: 'No pudimos enviar la constancia a tu correo, pero tu solicitud sí quedó registrada. Guarda este código.' }
        : { tone: 'info', text: 'No indicaste correo, por eso no hay constancia por correo. Guarda este código.' };
    }
    return null;
  }

  function longDate(ymd) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
    if (!m) return ymd || '';
    try {
      return new Intl.DateTimeFormat('es-PE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })
        .format(new Date(Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]))));
    } catch (e) { return ymd; }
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
    const again = el('button', { type: 'button', id: 'again', class: 'min-h-[48px] rounded-md bg-[#bd4944] px-5 text-sm font-bold text-white hover:bg-[#aa3837]' }, 'Hacer otra solicitud');
    again.addEventListener('click', startAnother);
    const wa = receiptBox.dataset.wa;
    const summary = [longDate(receipt.date), receipt.time, receipt.guests ? `${receipt.guests} ${Number(receipt.guests) === 1 ? 'persona' : 'personas'}` : '', receipt.area].filter(Boolean).join(' · ');

    const nodes = [
      el('h2', { id: 'receipt-title', class: 'serif text-3xl font-semibold' }, 'Solicitud de reserva recibida'),
      el('p', { class: 'mt-2 inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-bold uppercase tracking-wider text-amber-950' }, 'Pendiente de confirmación'),
      el('dl', { class: 'mt-4 grid grid-cols-1 gap-y-1 sm:grid-cols-[auto_1fr] sm:items-center sm:gap-x-4 sm:gap-y-2' },
        el('dt', { class: 'mt-3 text-xs font-bold uppercase tracking-wider text-[#a43f3a] first:mt-0 sm:mt-0' }, 'Código de reserva'),
        el('dd', { class: 'flex flex-wrap items-center gap-3' }, codeNode, copyButton),
        summary ? el('dt', { class: 'mt-3 text-xs font-bold uppercase tracking-wider text-[#a43f3a] first:mt-0 sm:mt-0' }, 'Solicitud') : null,
        summary ? el('dd', { class: 'font-medium' }, summary) : null),
      receipt.message ? el('p', { class: 'mt-4' }, receipt.message) : null,
      receipt.id ? null : el('p', { class: 'mt-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900' }, 'El servidor no devolvió un código para tu solicitud. Confírmala por WhatsApp antes de darla por registrada.'),
      el('p', { class: 'mt-4 rounded-lg border border-amber-400 bg-amber-50 px-4 py-3 text-amber-950' },
        el('strong', {}, 'Tu reserva todavía no está confirmada. '),
        'Solo estará confirmada cuando el restaurante te contacte. Guarda este código para consultar tu reserva.'),
      note ? el('p', { class: 'mt-4 rounded-lg border px-4 py-3 ' + toneClass[note.tone] }, note.text) : null,
      el('div', { class: 'mt-5 flex flex-wrap items-center gap-x-6 gap-y-3' },
        again,
        wa ? el('a', { class: 'inline-flex min-h-[44px] items-center text-sm font-semibold underline', href: wa, target: '_blank', rel: 'noopener' }, 'Escribir por WhatsApp', el('span', { class: 'sr-only' }, ' (se abre en otra pestaña)')) : null)
    ];
    receiptBox.replaceChildren(...nodes.filter(Boolean));
    form.hidden = true;
    if (pendingBox) pendingBox.hidden = true;
    receiptBox.hidden = false;
    if (moveFocus) receiptBox.focus();
  }

  function startAnother() {
    if (form.dataset.serviceEnabled === '0') { window.location.reload(); return; }
    clearReceipt();
    R.complete(store);
    receiptBox.hidden = true;
    receiptBox.replaceChildren();
    lockFields(false);
    form.reset();
    requestField.value = R.newRequestId();
    clearAlert();
    setStatus('');
    retryButton.hidden = true;
    form.hidden = false;
    syncDateBounds();
    renderSlot();
    window.scrollTo({ top: 0 });
    const main = $('contenido');
    if (main) main.focus();
  }

  /* ------------------------------ envío con reintentos ------------------------------ */
  async function refreshCsrf() {
    try {
      const response = await fetch(window.location.pathname + window.location.search, {
        credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' }
      });
      if (!response.ok) return false;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const fresh = doc.querySelector('#reservation-form input[name="csrf_token"]');
      if (fresh && fresh.value && csrfField && fresh.value !== csrfField.value) {
        csrfField.value = fresh.value;
        return true;
      }
    } catch (e) { /* sin red: no se pudo renovar */ }
    return false;
  }

  function onSuccess(receipt, extra) {
    R.complete(store);
    Object.assign(receipt, extra, { ts: Date.now() });
    saveReceipt(receipt);
    showReceipt(receipt, true);
  }

  function onFailure(result) {
    const info = R.describeFailure(result, 'solicitud');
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

    const slot = renderSlot();
    if (!R.pending(store) && (slot.level === 'past' || slot.level === 'outside')) {
      showAlert(slot.text, timeInput);
      return;
    }

    const areaOption = form.elements.area_id.selectedOptions[0];
    const extra = {
      emailGiven: Boolean((form.elements.email.value || '').trim()),
      date: dateInput.value,
      time: timeInput.value,
      guests: form.elements.guests.value,
      area: areaOption ? areaOption.textContent.trim().split(' · ')[0] : ''
    };
    const entries = [...new FormData(form).entries()];
    const sig = R.signature(entries, IGNORED_FIELDS);
    const intent = R.prepare({ store, signature: sig, initialId: requestField.value, entries });
    if (intent.blocked) { restorePending(); return; }
    requestField.value = intent.id;
    restoreAttempt({ id: intent.id, payload: intent.payload });
    lockFields(true);

    setBusy(true);
    setStatus(intent.reused ? 'Reenviando tu solicitud con el mismo identificador…' : 'Enviando tu solicitud…');
    const result = await R.submit({
      url: 'api.php?action=add_reservation',
      buildBody: () => { const body = new FormData(); intent.payload.forEach(p => body.append(...p)); body.set('request_id', intent.id); body.set('csrf_token', csrfField.value); return body; },
      maxAttempts: autoRetry ? maxAttempts : 1,
      timeoutMs: 15000,
      refreshToken: refreshCsrf,
      onAttempt: (n, max, last) => {
        if (n > 1 && last) setStatus(`${R.describeFailure(last, 'solicitud').short} Reintentando automáticamente (intento ${n} de ${max})…`);
      }
    });
    setStatus('');
    setBusy(false);
    if (result.ok) onSuccess(R.normalizeSuccess(result.data), extra);
    else onFailure(result);
  });

  retryButton.addEventListener('click', () => submitButton.click());

  /* ----------------------------------- arranque ----------------------------------- */
  syncDateBounds();
  renderSlot();
  renderHoursStatus();
  window.setInterval(() => { renderSlot(); renderHoursStatus(); }, 60000);

  const saved = loadReceipt();
  if (saved || R.pending(store)) document.getElementById('reservation-flow').hidden = false;
  if (saved) {
    showReceipt(saved, false);
  } else if (R.pending(store)) {
    restorePending();
    renderSlot();
  }
})();
