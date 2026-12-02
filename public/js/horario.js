/*!
 * horario.js · Ayuki · pantallas públicas
 * ---------------------------------------------------------------------------
 * Interpreta el texto libre `opening_hours` (por ejemplo
 * "Lunes a domingo 12:00 - 22:00" o "Mar-Dom 1:00 p. m. - 11:00 p. m.") para:
 *   - mostrar "abierto / fuera del horario publicado" en pedido.php,
 *   - avisar (sin bloquear) si una reserva cae fuera del horario publicado.
 *
 * Reglas de prudencia:
 *   - Si el texto no se entiende con claridad, parse() devuelve null y las
 *     pantallas muestran SOLO el texto publicado (no afirman nada).
 *   - El servidor sigue siendo la autoridad: estos avisos son informativos.
 *   - La hora se evalúa en la zona horaria del negocio (data-tz), no en la del
 *     dispositivo.
 *
 * Se puede cargar en el navegador (window.AyukiHours) o con require() en Node.
 * ---------------------------------------------------------------------------
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.AyukiHours = factory();
}(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  var DAY_INDEX = {
    domingo: 0, domingos: 0, dom: 0,
    lunes: 1, lun: 1,
    martes: 2, mar: 2,
    miercoles: 3, mie: 3,
    jueves: 4, jue: 4,
    viernes: 5, vie: 5,
    sabado: 6, sabados: 6, sab: 6
  };
  var DAY_LABEL = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
  var DAY_WORD = '(?:domingos?|lunes|martes|miercoles|jueves|viernes|sabados?|dom|lun|mar|mie|jue|vie|sab)';
  var RE_DAY_RANGE = new RegExp('\\b' + DAY_WORD + '\\b\\.?\\s*(?:-|a|al|hasta)\\s*\\b' + DAY_WORD + '\\b\\.?', 'g');
  var RE_DAY = new RegExp('\\b' + DAY_WORD + '\\b\\.?', 'g');
  var RE_ALL = /\b(?:todos los dias(?: de la semana)?|diario|cada dia)\b/g;
  var RE_CLOSED = /\b(?:cerrado|cerrados|cerramos|descanso|no atendemos)\b/g;
  var RE_TIME = /(\d{1,2})(?::(\d{2}))?\s*(am|pm)?\s*(?:-|a|hasta)\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)?/g;

  function normalize(text) {
    var t = String(text || '').toLowerCase();
    t = t.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    t = t.replace(/[–—−]/g, '-');
    t = t.replace(/(\d{1,2})h(\d{2})\b/g, '$1:$2');
    t = t.replace(/(\d)\s*(?:horas?|hrs?|hs|h)\b\.?/g, '$1');
    t = t.replace(/(\d)\s*a\s*\.?\s*m\b\.?/g, '$1 am');
    t = t.replace(/(\d)\s*p\s*\.?\s*m\b\.?/g, '$1 pm');
    return t.replace(/\s+/g, ' ').trim();
  }

  function dayOf(word) {
    var key = String(word).replace(/\./g, '').trim();
    return DAY_INDEX[key];
  }

  function expandRange(startWord, endWord) {
    var from = dayOf(startWord);
    var to = dayOf(endWord);
    if (from === undefined || to === undefined) return [];
    var out = [];
    var d = from;
    for (var i = 0; i < 7; i++) {
      out.push(d);
      if (d === to) break;
      d = (d + 1) % 7;
    }
    return out;
  }

  function toMinutes(hour, minute, meridiem) {
    var h = hour;
    if (meridiem === 'pm' && h < 12) h += 12;
    if (meridiem === 'am' && h === 12) h = 0;
    return h * 60 + (minute || 0);
  }

  // Devuelve [apertura, cierre] en minutos; cierre > 1440 indica que cruza la medianoche.
  function readRange(m) {
    var h1 = Number(m[1]);
    var m1 = m[2] ? Number(m[2]) : 0;
    var mer1 = m[3] || '';
    var h2 = Number(m[4]);
    var m2 = m[5] ? Number(m[5]) : 0;
    var mer2 = m[6] || '';
    if (h1 > 24 || h2 > 24 || m1 > 59 || m2 > 59) return null;
    var inheritedOpen = !mer1 && !!mer2;
    if (inheritedOpen) mer1 = mer2;
    else if (mer1 && !mer2) mer2 = mer1;
    var open = toMinutes(h1, m1, mer1);
    var close = toMinutes(h2, m2, mer2);
    if (inheritedOpen && open >= close && close < 1440) {
      open = toMinutes(h1, m1, mer1 === 'pm' ? 'am' : 'pm'); // "9 - 5 pm" => 9:00 a 17:00
    }
    if (open === close) return null;
    if (close <= open) close += 1440;
    return [open, close];
  }

  function tokenize(t) {
    var tokens = [];
    function collect(re, type) {
      var m;
      re.lastIndex = 0;
      while ((m = re.exec(t)) !== null) {
        tokens.push({ type: type, start: m.index, end: m.index + m[0].length, m: m });
        if (m[0].length === 0) re.lastIndex += 1;
      }
    }
    collect(RE_ALL, 'all');
    collect(RE_CLOSED, 'closed');
    collect(RE_DAY_RANGE, 'drange');
    collect(RE_DAY, 'day');
    collect(RE_TIME, 'time');
    tokens.sort(function (a, b) { return a.start - b.start || (b.end - b.start) - (a.end - a.start); });
    var out = [];
    var last = -1;
    tokens.forEach(function (tk) {
      if (tk.start >= last) { out.push(tk); last = tk.end; }
    });
    return out;
  }

  /**
   * parse(texto) -> { days: { 0..6: [[apertura, cierre], ...] } } | null
   * 0 = domingo ... 6 = sábado. Devuelve null si no hay ningún rango horario claro.
   */
  function parse(text) {
    var t = normalize(text);
    if (!t) return null;
    var tokens = tokenize(t);
    var days = { 0: [], 1: [], 2: [], 3: [], 4: [], 5: [], 6: [] };
    var groupDays = [];
    var groupClosed = false; // el grupo ya recibió rangos o "cerrado": el siguiente día abre otro grupo
    var found = 0;
    var anyDayToken = tokens.some(function (tk) { return tk.type === 'day' || tk.type === 'drange' || tk.type === 'all'; });

    function addDays(list) {
      list.forEach(function (d) { if (groupDays.indexOf(d) === -1) groupDays.push(d); });
    }

    tokens.forEach(function (tk) {
      if (tk.type === 'day' || tk.type === 'drange' || tk.type === 'all') {
        if (groupClosed) { groupDays = []; groupClosed = false; }
        if (tk.type === 'all') addDays([0, 1, 2, 3, 4, 5, 6]);
        else if (tk.type === 'day') addDays([dayOf(tk.m[0])]);
        else {
          var words = tk.m[0].match(new RegExp(DAY_WORD, 'g')) || [];
          addDays(expandRange(words[0], words[words.length - 1]));
        }
      } else if (tk.type === 'closed') {
        groupDays.forEach(function (d) { days[d] = []; });
        groupClosed = true;
      } else if (tk.type === 'time') {
        var range = readRange(tk.m);
        if (!range) return;
        var target = groupDays.length ? groupDays : (anyDayToken ? [] : [0, 1, 2, 3, 4, 5, 6]);
        if (!target.length) return;
        target.forEach(function (d) { days[d].push(range); });
        groupClosed = true;
        found += 1;
      }
    });
    return found ? { days: days } : null;
  }

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function formatTime(minutes) {
    var m = ((minutes % 1440) + 1440) % 1440;
    return pad(Math.floor(m / 60)) + ':' + pad(m % 60);
  }

  /**
   * status(parsed, { day, minutes }) ->
   *   { open: true,  closesAt }                      o
   *   { open: false, next: { dayOffset, at, day } | null }
   */
  function status(parsed, now) {
    if (!parsed) return null;
    var today = parsed.days[now.day] || [];
    var yesterday = parsed.days[(now.day + 6) % 7] || [];
    var i;
    var r;
    for (i = 0; i < today.length; i++) {
      r = today[i];
      if (now.minutes >= r[0] && now.minutes < r[1]) return { open: true, closesAt: r[1] % 1440 };
    }
    for (i = 0; i < yesterday.length; i++) {
      r = yesterday[i];
      if (r[1] > 1440 && now.minutes < r[1] - 1440) return { open: true, closesAt: r[1] - 1440 };
    }
    var best = null;
    today.forEach(function (range) {
      if (range[0] > now.minutes && (best === null || range[0] < best)) best = range[0];
    });
    if (best !== null) return { open: false, next: { dayOffset: 0, at: best, day: now.day } };
    for (var offset = 1; offset <= 7; offset++) {
      var d = (now.day + offset) % 7;
      var ranges = parsed.days[d] || [];
      if (ranges.length) {
        var first = ranges.reduce(function (min, range) { return range[0] < min ? range[0] : min; }, 1440);
        return { open: false, next: { dayOffset: offset, at: first, day: d } };
      }
    }
    return { open: false, next: null };
  }

  function describe(s) {
    if (!s) return '';
    if (s.open) return 'Abierto ahora, hasta las ' + formatTime(s.closesAt);
    if (!s.next) return 'Fuera del horario publicado';
    var when = s.next.dayOffset === 0 ? 'hoy' : (s.next.dayOffset === 1 ? 'mañana' : 'el ' + DAY_LABEL[s.next.day]);
    return 'Fuera del horario publicado; abrimos ' + when + ' a las ' + formatTime(s.next.at);
  }

  /** Hora actual (o la de `date`) en la zona horaria del negocio. */
  function nowInZone(timeZone, date) {
    var d = date || new Date();
    var weekdays = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
    try {
      var parts = new Intl.DateTimeFormat('en-US', {
        timeZone: timeZone,
        year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', weekday: 'short', hourCycle: 'h23'
      }).formatToParts(d);
      var o = {};
      parts.forEach(function (p) { o[p.type] = p.value; });
      var hour = Number(o.hour) % 24;
      var minute = Number(o.minute);
      return {
        day: weekdays[o.weekday],
        minutes: hour * 60 + minute,
        ymd: o.year + '-' + o.month + '-' + o.day,
        hhmm: pad(hour) + ':' + pad(minute)
      };
    } catch (e) {
      return {
        day: d.getDay(),
        minutes: d.getHours() * 60 + d.getMinutes(),
        ymd: d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()),
        hhmm: pad(d.getHours()) + ':' + pad(d.getMinutes())
      };
    }
  }

  /** Día de la semana (0 = domingo) de una fecha AAAA-MM-DD, sin depender de la zona horaria del dispositivo. */
  function dayOfWeek(ymd) {
    var date = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
    return date ? new Date(Date.UTC(Number(date[1]), Number(date[2]) - 1, Number(date[3]))).getUTCDay() : null;
  }

  /** ¿La fecha (AAAA-MM-DD) y hora (HH:MM) caen dentro del horario? null si no se puede saber. */
  function fits(parsed, ymd, hhmm) {
    var day = dayOfWeek(ymd);
    var time = /^(\d{1,2}):(\d{2})/.exec(String(hhmm || ''));
    if (!parsed || day === null || !time) return null;
    return status(parsed, { day: day, minutes: Number(time[1]) * 60 + Number(time[2]) }).open;
  }

  /** Resumen legible de los rangos de un día (para mensajes de ayuda). */
  function rangesLabel(parsed, day) {
    var ranges = (parsed && parsed.days[day]) || [];
    if (!ranges.length) return 'cerrado';
    return ranges.map(function (r) { return formatTime(r[0]) + ' a ' + formatTime(r[1]); }).join(' y ');
  }

  return {
    normalize: normalize,
    parse: parse,
    status: status,
    describe: describe,
    nowInZone: nowInZone,
    dayOfWeek: dayOfWeek,
    fits: fits,
    formatTime: formatTime,
    rangesLabel: rangesLabel,
    DAY_LABEL: DAY_LABEL
  };
}));
