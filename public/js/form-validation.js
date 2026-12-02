/*
 * form-validation.js · Ayuki · validación de formularios públicos
 * ---------------------------------------------------------------------------
 * Mantiene los filtros y mensajes originales (teléfono, números, correo) y
 * mejora la accesibilidad:
 *  - cada mensaje queda ASOCIADO a su campo con aria-describedby (el lector de
 *    pantalla lo anuncia al enfocar el campo);
 *  - no se muestra un error mientras la persona aún está escribiendo por
 *    primera vez; aparece al salir del campo (blur) o al enviar;
 *  - al enviar con errores se anuncia un resumen (role="alert") y el foco va
 *    al primer campo inválido;
 *  - funciona con <form novalidate>: así el navegador no interrumpe con su
 *    globo nativo y todos los mensajes se ven de la misma forma;
 *  - al restablecer el formulario se limpian errores y resumen.
 * El servidor sigue siendo la autoridad: esto es solo ayuda al llenar.
 * ---------------------------------------------------------------------------
 */
(() => {
  'use strict';

  const phonePattern = /^[+\d\s().-]+$/;
  const integerPattern = /^\d+$/;
  const decimalPattern = /^\d+(?:\.\d*)?$/;

  const isField = node => node instanceof HTMLInputElement || node instanceof HTMLTextAreaElement || node instanceof HTMLSelectElement;
  const fieldKey = input => input.name || input.id || 'field';

  function findErrorNode(input) {
    const key = fieldKey(input);
    return input.parentElement
      ? [...input.parentElement.querySelectorAll('[data-field-error-for]')].find(node => node.dataset.fieldErrorFor === key) || null
      : null;
  }

  // El nodo vive dentro del <label>: se oculta a la API de accesibilidad (aria-hidden) para que NO pase a
  // formar parte del nombre del campo, y se expone como descripción con aria-describedby.
  function errorNode(input) {
    let node = findErrorNode(input);
    if (!node) {
      node = document.createElement('small');
      node.dataset.fieldErrorFor = fieldKey(input);
      node.id = 'err-' + fieldKey(input).replace(/[^\w-]/g, '_') + '-' + Math.random().toString(36).slice(2, 7);
      node.className = 'block mt-1 text-xs font-medium text-red-700';
      node.setAttribute('aria-hidden', 'true');
      node.hidden = true;
      input.insertAdjacentElement('afterend', node);
    }
    return node;
  }

  function setDescribedBy(input, id, on) {
    const tokens = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean).filter(token => token !== id);
    if (on) tokens.push(id);
    if (tokens.length) input.setAttribute('aria-describedby', tokens.join(' '));
    else input.removeAttribute('aria-describedby');
  }

  function digitsOnly(value) {
    return value.replace(/\D/g, '');
  }

  function messageFor(input) {
    const value = input.value.trim();
    if (input.required && !value) return input instanceof HTMLSelectElement ? 'Selecciona una opción de la lista.' : 'Completa este campo.';
    if (!value) return '';
    if (input.type === 'email' && !input.validity.valid) return 'Escribe un correo válido, por ejemplo nombre@dominio.com.';
    if (input.type === 'tel' || ['phone', 'whatsapp_number'].includes(input.name)) {
      if (!phonePattern.test(value)) return 'Usa solo números y símbolos telefónicos (+, espacios, paréntesis o guiones).';
      const digits = digitsOnly(value);
      if (digits.length < 7 || digits.length > 15) return 'El teléfono debe tener entre 7 y 15 dígitos.';
    }
    if (input.type === 'number') {
      const integer = input.step === '1' || input.step === 'any' ? input.step === '1' : Number.isInteger(Number(input.step || 1));
      if (!(integer ? integerPattern : decimalPattern).test(value)) return integer ? 'Ingresa solo números enteros.' : 'Ingresa un número válido; usa punto para los decimales.';
      if (!input.validity.valid) return input.validationMessage || 'Revisa el valor permitido.';
    }
    if (!input.validity.valid) return input.validationMessage || 'Revisa este campo.';
    return '';
  }

  function showError(input, message) {
    const node = errorNode(input);
    node.textContent = message;
    node.hidden = false;
    setDescribedBy(input, node.id, true);
    input.setAttribute('aria-invalid', 'true');
    input.classList.add('!border-red-500');
  }

  function clearError(input) {
    const node = findErrorNode(input);
    if (node) {
      node.textContent = '';
      node.hidden = true;
      setDescribedBy(input, node.id, false);
    }
    input.removeAttribute('aria-invalid');
    input.classList.remove('!border-red-500');
  }

  /**
   * mode: 'typing' (muestra solo si ya se tocó el campo o ya había error visible),
   *       'blur'   (campo tocado: muestra), 'force' (envío: muestra siempre).
   */
  function validateField(input, mode = 'typing') {
    if (!isField(input)) return true;
    if (input.type === 'hidden' || input.type === 'file' || input.type === 'checkbox' || input.type === 'radio' || input.disabled) return true;
    const message = messageFor(input);
    if (!message) { clearError(input); return true; }
    const existing = findErrorNode(input);
    const alreadyVisible = Boolean(existing && !existing.hidden);
    if (mode === 'force' || mode === 'blur' || input.dataset.validationTouched === 'true' || alreadyVisible) showError(input, message);
    return false;
  }

  function labelText(input) {
    const label = input.closest('label');
    if (label) {
      const textNode = [...label.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
      if (textNode) return textNode.textContent.trim();
    }
    return input.getAttribute('aria-label') || input.name || 'campo';
  }

  // El resumen vive JUSTO ANTES del formulario (no dentro de su rejilla) y se crea al cargar la página,
  // vacío, para que el lector de pantalla lo trate como región viva fiable (role="alert").
  const summaries = new WeakMap();

  function summaryNode(form) {
    let node = summaries.get(form);
    if (!node) {
      node = document.createElement('div');
      node.dataset.errorSummary = '';
      node.setAttribute('role', 'alert');
      form.insertAdjacentElement('beforebegin', node);
      summaries.set(form, node);
    }
    return node;
  }

  function updateSummary(form, invalid) {
    const node = summaryNode(form);
    if (!invalid.length) {
      node.textContent = '';
      node.className = '';
      return;
    }
    const names = invalid.map(labelText);
    node.textContent = `Revisa ${invalid.length === 1 ? '1 campo' : invalid.length + ' campos'}: ${names.join(', ')}.`;
    node.className = 'mb-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-900';
  }

  document.querySelectorAll('form[novalidate]').forEach(summaryNode);

  function numericAllowed(input, value) {
    const integer = input.step === '1';
    return (integer ? /^\d*$/ : /^\d*(?:\.\d*)?$/).test(value);
  }

  document.addEventListener('beforeinput', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement)) return;
    if (input.type === 'number' && event.data && !numericAllowed(input, input.value.slice(0, input.selectionStart ?? input.value.length) + event.data + input.value.slice(input.selectionEnd ?? input.value.length))) {
      event.preventDefault();
      return;
    }
    if ((input.type === 'tel' || ['phone', 'whatsapp_number'].includes(input.name)) && event.data && !/^[+\d\s().-]+$/.test(event.data)) event.preventDefault();
  });

  document.addEventListener('paste', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !(input.type === 'number' || input.type === 'tel' || ['phone', 'whatsapp_number'].includes(input.name))) return;
    const pasted = event.clipboardData?.getData('text') || '';
    const accepted = input.type === 'number'
      ? pasted.replace(input.step === '1' ? /[^\d]/g : /[^\d.]/g, '').replace(/(\..*)\./g, '$1')
      : pasted.replace(/[^+\d\s().-]/g, '');
    if (accepted !== pasted) {
      event.preventDefault();
      input.value = accepted;
      input.dispatchEvent(new Event('input', {bubbles: true}));
    }
  });

  document.addEventListener('input', event => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement || input instanceof HTMLTextAreaElement || input instanceof HTMLSelectElement)) return;
    if (input instanceof HTMLInputElement && (input.type === 'tel' || ['phone', 'whatsapp_number'].includes(input.name))) {
      const cleaned = input.value.replace(/[^+\d\s().-]/g, '');
      if (cleaned !== input.value) input.value = cleaned;
    }
    validateField(input, 'typing');
  });

  // Los <select> y los campos date/time notifican con "change"; se revalida igual que al escribir.
  document.addEventListener('change', event => {
    const input = event.target;
    if (input instanceof HTMLSelectElement || (input instanceof HTMLInputElement && ['date', 'time'].includes(input.type))) validateField(input, 'typing');
  });

  document.addEventListener('blur', event => {
    const input = event.target;
    if (!isField(input)) return;
    input.dataset.validationTouched = 'true';
    validateField(input, 'blur');
  }, true);

  document.addEventListener('reset', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    window.setTimeout(() => {
      for (const input of form.elements) {
        if (isField(input)) { clearError(input); delete input.dataset.validationTouched; }
      }
      updateSummary(form, []);
    }, 0);
  });

  document.addEventListener('submit', event => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;
    const invalid = [];
    for (const input of form.elements) {
      if (!validateField(input, 'force')) invalid.push(input);
    }
    updateSummary(form, invalid);
    if (invalid.length) {
      event.preventDefault();
      event.stopImmediatePropagation();
      invalid[0].focus();
    }
  }, true);
})();
