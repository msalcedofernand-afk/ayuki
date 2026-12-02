/*!
 * request-id.js · Ayuki · pantallas públicas
 * ---------------------------------------------------------------------------
 * Responsabilidades:
 *  1) Ciclo de vida del request_id (identificador anti-duplicados):
 *       - se genera en el navegador como UUID v4 SIN guiones: 32 caracteres
 *         hexadecimales en minúscula; la API acepta cualquier 32 hex, sin exigir v4;
 *       - se guarda en sessionStorage junto con una HUELLA del contenido enviado;
 *       - se REUTILIZA mientras el contenido sea idéntico (reintento, recarga de
 *         página, respuesta perdida) y se RENUEVA si el contenido cambia, tras un
 *         éxito o ante un 409 request_id_conflict. Un resultado incierto conserva contenido y clave.
 *  2) Envío con reintentos automáticos usando SIEMPRE el mismo request_id:
 *       - reintenta ante red caída, tiempo agotado, respuesta ilegible y
 *         408/425/429/500/502/503/504;
 *       - ante 403/419 renueva el token CSRF una sola vez y reintenta;
 *       - 409 request_in_progress permite reintentos acotados con la misma clave;
 *         otros 409 y rechazos definitivos no se reintentan automáticamente.
 *
 * Privacidad: la copia del envío contiene datos personales en sessionStorage
 * de esta pestaña; se elimina al confirmar el éxito. Sin almacenamiento solo
 * persiste en memoria hasta abandonar la página. No incluye el token CSRF.
 *
 * Contrato de la API que este archivo NO modifica:
 *   éxito:  { success:true, id, total, email_notified, message }
 *   error:  { success:false, error }
 *
 * Se puede cargar en el navegador (window.AyukiRequest) o con require() en Node.
 * ---------------------------------------------------------------------------
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.AyukiRequest = factory();
}(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var ID_PATTERN = /^[a-f0-9]{32}$/;                                    // 32 hex cualesquiera
  var UUID4_PATTERN = /^[a-f0-9]{12}4[a-f0-9]{3}[89ab][a-f0-9]{15}$/;   // UUID v4 sin guiones: estrategia de generación, NO requisito de aceptación
  var CONFLICT_CODE = 'request_id_conflict';                            // code del 409 por request_id repetido con otro contenido
  var RETRYABLE_STATUS = [408, 425, 429, 500, 502, 503, 504];
  var DEFAULT_TTL_MS = 0; // No caducar una solicitud incierta: perder su clave permite duplicados.

  /* ------------------------------ utilidades ------------------------------ */

  function randomBytes(size, cryptoObj) {
    var bytes = new Uint8Array(size);
    var c = cryptoObj || (typeof crypto !== 'undefined' ? crypto : null);
    if (c && typeof c.getRandomValues === 'function') {
      c.getRandomValues(bytes);
    } else {
      for (var i = 0; i < size; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    return bytes;
  }
  function toHex(bytes) {
    var out = '';
    for (var j = 0; j < bytes.length; j++) out += (bytes[j] < 16 ? '0' : '') + bytes[j].toString(16);
    return out;
  }

  function randomHex(byteCount, cryptoObj) {
    return toHex(randomBytes(byteCount || 16, cryptoObj));
  }

  /** request_id: UUID v4 sin guiones (32 hex en minúscula, con los bits de versión 4 y de variante RFC 4122). */
  function newRequestId(cryptoObj) {
    var bytes = randomBytes(16, cryptoObj);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    return toHex(bytes);
  }

  // cyrb53: hash de 53 bits, determinista y sin dependencias (no es criptográfico).
  function hashString(text) {
    var h1 = 0xdeadbeef;
    var h2 = 0x41c6ce57;
    for (var i = 0, ch; i < text.length; i++) {
      ch = text.charCodeAt(i);
      h1 = Math.imul(h1 ^ ch, 2654435761);
      h2 = Math.imul(h2 ^ ch, 1597334677);
    }
    h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
    h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);
    return (4294967296 * (2097151 & h2) + (h1 >>> 0)).toString(16);
  }

  /**
   * Huella del contenido: independiente del orden de los campos y de los
   * sin normalizar los valores: también detecta espacios distintos. `entries` puede ser FormData/URLSearchParams o un
   * arreglo de pares [nombre, valor]. `ignore` lista nombres que no cuentan
   * (token CSRF, request_id).
   */
  function signature(entries, ignore) {
    var skip = {};
    (ignore || []).forEach(function (name) { skip[name] = true; });
    var list = (entries && typeof entries.entries === 'function' && !Array.isArray(entries))
      ? Array.from(entries.entries())
      : (entries || []);
    var pairs = [];
    list.forEach(function (pair) {
      var name = String(pair[0]);
      var value = pair[1];
      var type = typeof value;
      if (skip[name] || (type !== 'string' && type !== 'number' && type !== 'boolean')) return;
      pairs.push([name, String(value)]);
    });
    pairs.sort((a, b) => JSON.stringify(a).localeCompare(JSON.stringify(b)));
    return hashString(JSON.stringify(pairs));
  }

  /* --------------------------- almacén del intento -------------------------- */

  function createStore(storage, key, options) {
    var opts = options || {};
    var ttl = opts.ttlMs === undefined ? DEFAULT_TTL_MS : opts.ttlMs;
    var now = opts.now || Date.now;
    // La memoria solo sustituye a sessionStorage cuando este NO está disponible (bloqueado, modo privado,
    // cuota llena). Si funciona y la entrada desapareció (otra pestaña, limpieza manual), se respeta que no exista.
    var memory = null;
    var useMemory = !storage;

    function clear() {
      memory = null;
      if (useMemory) return;
      try { storage.removeItem(key); } catch (e) { useMemory = true; }
    }
    function read() {
      var entry = null;
      if (useMemory) {
        entry = memory;
      } else {
        try {
          var raw = storage.getItem(key);
          entry = raw ? JSON.parse(raw) : null;
        } catch (e) {
          if (e instanceof SyntaxError) entry = null;          // contenido dañado: se ignora
          else { useMemory = true; entry = memory; }            // almacenamiento inaccesible
        }
      }
      if (entry && ttl && now() - Number(entry.ts || 0) > ttl) { clear(); return null; }
      return entry;
    }
    function write(entry) {
      memory = entry;
      if (useMemory) return;
      try { storage.setItem(key, JSON.stringify(entry)); } catch (e) { useMemory = true; }
    }
    return { read: read, write: write, clear: clear };
  }

  /**
   * Decide qué request_id usar para este envío.
   *  - Mismo contenido que el último intento sin resolver  -> reutiliza su id.
   *  - Intento incierto -> SIEMPRE la clave y copia originales.
   *  - Cambios tras rechazo definitivo, o éxito previo -> id nuevo.
   * `initialId` (valor del campo hidden que entrega el servidor) solo se
   * aprovecha en el primer intento de la página, nunca para reemplazar un id
   * que ya se usó con otro contenido.
   */
  function prepare(options) {
    var store = options.store;
    var now = (options.now || Date.now)();
    var entry = store.read();
    // Mientras el resultado sea incierto, el contenido original es inmutable.
    // Las entradas antiguas sin copia no se pueden reconstruir con seguridad.
    if (entry && entry.state !== 'done' && entry.state !== 'rejected') {
      if (!Array.isArray(entry.payload) && !options.entries && entry.sig === options.signature && ID_PATTERN.test(String(entry.id))) {
        entry.state = 'sending'; store.write(entry); return { id: entry.id, reused: true };
      }
      if (!ID_PATTERN.test(String(entry.id)) || !Array.isArray(entry.payload)) {
        return { blocked: true, id: entry.id, reused: true };
      }
      entry.state = 'sending';
      entry.tries = (entry.tries || 1) + 1;
      store.write(entry);
      return { id: entry.id, reused: true, payload: entry.payload.map(p => p.slice()) };
    }
    if (entry && entry.sig === options.signature && ID_PATTERN.test(String(entry.id)) && entry.state !== 'done') {
      entry.state = 'sending';
      entry.tries = (entry.tries || 1) + 1;
      store.write(entry);
      return { id: entry.id, reused: true, payload: entry.payload };
    }
    var id = (!entry && options.initialId && ID_PATTERN.test(String(options.initialId)))
      ? String(options.initialId)
      : newRequestId(options.crypto);
    var payload = options.entries ? Array.from(options.entries).filter(p => p[0] !== 'csrf_token' && p[0] !== 'request_id').map(p => [String(p[0]), String(p[1])]) : undefined;
    store.write({ id: id, sig: options.signature, ts: now, state: 'sending', tries: 1, payload: payload });
    return { id: id, reused: false, payload: payload };
  }

  function markFailed(store) {
    var entry = store.read();
    if (entry) { entry.state = 'failed'; entry.uncertain = true; store.write(entry); }
  }
  // Tras un éxito el id queda "gastado": se conserva una marca (sin datos personales) para que
  // prepare() nunca vuelva a adoptar ese id desde el campo hidden de la página.
  function complete(store) {
    var entry = store.read();
    if (entry) { entry.state = 'done'; entry.ts = Date.now(); delete entry.payload; delete entry.uncertain; store.write(entry); }
  }
  function reject(store) {
    var entry = store.read();
    if (entry && !entry.uncertain) { entry.state = 'rejected'; store.write(entry); }
  }
  function rotate(store, cryptoObj) { store.clear(); return newRequestId(cryptoObj); }
  function pending(store) {
    var entry = store.read();
    return entry && entry.state !== 'done' && entry.state !== 'rejected' ? entry : null;
  }

  /* ----------------------------- respuesta de API --------------------------- */

  function emailFlag(value) {
    if (value === true || value === 1 || value === '1' || value === 'true') return true;
    if (value === false || value === 0 || value === '0' || value === 'false') return false;
    return null;
  }

  /** Normaliza { success, id, total, email_notified, message } sin renombrar nada en la API. */
  function normalizeSuccess(data) {
    var total = (data && data.total !== undefined && data.total !== null && data.total !== '')
      ? Number(data.total) : null;
    return {
      id: data && data.id !== undefined && data.id !== null ? String(data.id) : '',
      total: total !== null && isFinite(total) ? total : null,
      emailNotified: emailFlag(data ? data.email_notified : undefined),
      message: data && data.message ? String(data.message) : ''
    };
  }

  function messageOf(data) {
    if (!data || typeof data !== 'object') return '';
    return String(data.error || data.message || '');
  }

  function codeOf(data) {
    return data && typeof data === 'object' && typeof data.code === 'string' ? data.code : '';
  }

  function classify(status, data) {
    var message = messageOf(data);
    if (status >= 200 && status < 300) {
      if (data === null) return { kind: 'parse', retryable: true };
      if (data.success === true) return { kind: 'ok', retryable: false };
      return { kind: 'rejected', retryable: false };
    }
    if (status === 403 || status === 419 || ((status === 400 || status === 401) && /csrf|token|sesi[oó]n/i.test(message))) {
      return { kind: 'csrf', retryable: false };
    }
    // Los tres 409: en proceso (reintenta), clave/contenido en conflicto (rota sin reenvío),
    // negocio (muestra el mensaje sin rotar ni reintentar automáticamente).
    if (status === 409 && codeOf(data) === 'request_in_progress') return { kind: 'in-progress', retryable: true };
    if (status === 409) return codeOf(data) === CONFLICT_CODE ? { kind: 'conflict', retryable: false } : { kind: 'rejected', retryable: false };
    if (status === 400 || status === 422) return { kind: 'validation', retryable: false };
    if (status === 401) return { kind: 'auth', retryable: false };
    if (RETRYABLE_STATUS.indexOf(status) !== -1) return { kind: 'server', retryable: true };
    return { kind: status >= 500 ? 'server-fatal' : 'client', retryable: false };
  }

  function sleep(ms) { return new Promise(function (resolve) { setTimeout(resolve, ms); }); }

  function retryAfterMs(response) {
    try {
      var value = response && response.headers && response.headers.get && response.headers.get('Retry-After');
      var seconds = value ? Number(value) : NaN;
      return isFinite(seconds) && seconds > 0 ? Math.min(seconds, 10) * 1000 : 0;
    } catch (e) { return 0; }
  }

  /** Un intento HTTP. Nunca lanza: devuelve siempre un objeto de resultado. */
  async function attemptOnce(opts, fetchImpl, timeoutMs) {
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timedOut = false;
    var timer = null;
    if (controller) timer = setTimeout(function () { timedOut = true; controller.abort(); }, timeoutMs);
    try {
      var init = {
        method: 'POST',
        body: opts.buildBody(),
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
      };
      if (controller) init.signal = controller.signal;
      var response = await fetchImpl(opts.url, init);
      var text = await response.text();
      var data = null;
      try { data = JSON.parse(text); } catch (e) { data = null; }
      if (data !== null && typeof data !== 'object') data = null;
      var verdict = classify(response.status, data);
      return {
        ok: verdict.kind === 'ok',
        kind: verdict.kind,
        retryable: verdict.retryable,
        status: response.status,
        data: data,
        code: codeOf(data),
        message: messageOf(data),
        waitMs: retryAfterMs(response)
      };
    } catch (error) {
      return {
        ok: false,
        kind: timedOut ? 'timeout' : 'network',
        retryable: true,
        status: 0,
        data: null,
        message: '',
        waitMs: 0,
        error: error
      };
    } finally {
      if (timer) clearTimeout(timer);
    }
  }

  /**
   * Envía con reintentos. `buildBody()` se invoca en CADA intento, de modo que
   * el cuerpo siempre refleja el request_id y el token CSRF vigentes.
   *
   * options: { url, buildBody, fetch, maxAttempts, timeoutMs, delays, sleep,
   *            refreshToken, onAttempt }
   * Devuelve { ok, kind, status, data, message, retryable, attempts }.
   */
  async function submit(options) {
    var fetchImpl = options.fetch || (typeof fetch !== 'undefined' ? fetch.bind(globalThis) : null);
    var maxAttempts = Math.max(1, options.maxAttempts || 3);
    var timeoutMs = options.timeoutMs || 20000;
    var delays = options.delays || [1000, 2500, 5000];
    var sleepFn = options.sleep || sleep;
    var attempts = 0;
    var refreshed = false;
    var last = null;
    var uncertain = false;

    while (attempts < maxAttempts) {
      attempts += 1;
      if (options.onAttempt) options.onAttempt(attempts, maxAttempts, last);
      last = await attemptOnce(options, fetchImpl, timeoutMs);
      if (last.ok) { last.attempts = attempts; return last; }
      if (last.retryable) uncertain = true;

      if (last.kind === 'csrf' && !refreshed && typeof options.refreshToken === 'function') {
        refreshed = true;
        var renewed = false;
        try { renewed = await options.refreshToken(); } catch (e) { renewed = false; }
        if (renewed) { attempts -= 1; last.refreshed = true; continue; } // la renovación no consume un intento
      }

      if (!last.retryable || attempts >= maxAttempts) break;
      var base = delays[Math.min(attempts - 1, delays.length - 1)] || 0;
      var jitter = base ? Math.floor(Math.random() * 250) : 0;
      await sleepFn(Math.max(base + jitter, last.waitMs || 0));
    }
    last.attempts = attempts;
    last.uncertain = uncertain;
    return last;
  }

  /* ------------------------------ textos para UI ---------------------------- */

  /**
   * Traduce un resultado fallido a un mensaje para la persona usuaria.
   * Devuelve { text, short, retryable, rotateKey }.
   *  - retryable: se debe ofrecer "Reintentar envío" (mismo request_id).
   *  - rotateKey: hay que generar un request_id nuevo antes de volver a enviar.
   */
  function describeFailure(result, noun) {
    var thing = noun || 'solicitud';
    var serverText = result.message;
    var again = ' Pulsa «Reintentar envío»: usaremos el mismo identificador de solicitud para evitar duplicados.';
    switch (result.kind) {
      case 'in-progress':
        return { short: 'La solicitud sigue en proceso.', retryable: true, rotateKey: false,
          text: 'El servidor todavía está procesando tu ' + thing + '. Conservaremos la clave y los datos originales.' + again };
      case 'network':
        return { short: 'Sin conexión con el servidor.', retryable: true, rotateKey: false,
          text: 'No pudimos conectar con el servidor. Revisa tu conexión.' + again };
      case 'timeout':
        return { short: 'El servidor tardó demasiado.', retryable: true, rotateKey: false,
          text: 'El servidor tardó demasiado en responder. Tu ' + thing + ' pudo haberse registrado.' + again };
      case 'parse':
        return { short: 'Respuesta ilegible.', retryable: true, rotateKey: false,
          text: 'Recibimos una respuesta que no pudimos leer. Tu ' + thing + ' pudo haberse registrado.' + again };
      case 'server':
        return { short: 'Error temporal del servidor.', retryable: true, rotateKey: false,
          text: 'El servidor tuvo un problema temporal al procesar tu ' + thing + '.' + again };
      case 'server-fatal':
        return { short: 'Error del servidor.', retryable: false, rotateKey: false,
          text: serverText || 'El servidor no pudo procesar tu ' + thing + '. Escríbenos por WhatsApp.' };
      case 'conflict':
        return { short: 'Solicitud repetida con datos distintos.', retryable: false, rotateKey: true,
          text: 'Esta solicitud ya se había enviado con datos distintos. Revisa tus datos y vuelve a enviarla.' };
      case 'csrf':
        return { short: 'Sesión vencida.', retryable: false, rotateKey: false,
          text: 'Tu sesión venció o no pudimos validarla. Recarga la página y vuelve a enviar: tu ' + thing + ' no se envió.' };
      case 'auth':
        return { short: 'Se requiere iniciar sesión.', retryable: false, rotateKey: false,
          text: serverText || 'Necesitas iniciar sesión para continuar.' };
      case 'validation':
      case 'rejected':
      case 'client':
      default:
        return { short: 'Solicitud rechazada.', retryable: false, rotateKey: false,
          text: serverText || 'No se pudo registrar tu ' + thing + '. Revisa los datos e inténtalo de nuevo.' };
    }
  }

  return {
    ID_PATTERN: ID_PATTERN,
    UUID4_PATTERN: UUID4_PATTERN,
    CONFLICT_CODE: CONFLICT_CODE,
    randomHex: randomHex,
    newRequestId: newRequestId,
    hashString: hashString,
    signature: signature,
    createStore: createStore,
    prepare: prepare,
    markFailed: markFailed,
    reject: reject,
    complete: complete,
    rotate: rotate,
    pending: pending,
    normalizeSuccess: normalizeSuccess,
    classify: classify,
    submit: submit,
    describeFailure: describeFailure
  };
}));
