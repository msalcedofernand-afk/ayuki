(() => {
  'use strict';

  const mainSelector = '#admin-main';
  const demoMode = document.body.classList.contains('demo-mode');
  let submitting = false;
  let latestSummary = null;

  function currentMain() {
    return document.querySelector(mainSelector);
  }

  function setBusy(form, busy) {
    form.dataset.ajaxBusy = busy ? 'true' : 'false';
    form.querySelectorAll('button').forEach(button => {
      if (busy) {
        button.dataset.ajaxWasDisabled = button.disabled ? 'true' : 'false';
        button.disabled = true;
        button.classList.add('opacity-60', 'cursor-wait');
      } else {
        button.disabled = button.dataset.ajaxWasDisabled === 'true';
        delete button.dataset.ajaxWasDisabled;
        button.classList.remove('opacity-60', 'cursor-wait');
      }
    });
  }

  function showFormMessage(form, message, kind = 'error') {
    let output = form.querySelector('[data-ajax-message]');
    if (!output) {
      output = document.createElement('p');
      output.dataset.ajaxMessage = 'true';
      output.setAttribute('role', kind === 'error' ? 'alert' : 'status');
      output.className = 'rounded-lg border px-3 py-2 text-xs';
      form.prepend(output);
    }
    output.classList.remove('bg-red-50', 'text-red-800', 'border-red-200', 'bg-emerald-50', 'text-emerald-800', 'border-emerald-200');
    output.classList.add(...(kind === 'error'
      ? ['bg-red-50', 'text-red-800', 'border-red-200']
      : ['bg-emerald-50', 'text-emerald-800', 'border-emerald-200']));
    output.textContent = message;
  }

  function findFlashError(parsedPage) {
    const status = parsedPage.querySelector(`${mainSelector} [role="status"]`);
    if (!status) return '';
    return status.classList.contains('bg-red-50') ? status.textContent.trim() : '';
  }

  function showNewDataBanner() {
    const main = currentMain();
    if (!main || main.querySelector('[data-new-data-banner]')) return;
    const banner = document.createElement('div');
    banner.dataset.newDataBanner = 'true';
    banner.className = 'mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-950';
    const label = document.createElement('span');
    label.textContent = 'Hay pedidos o reservas nuevos. Actualiza para verlos.';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'rounded bg-[#1C1918] px-3 py-2 text-xs font-semibold text-white';
    button.textContent = 'Actualizar ahora';
    button.addEventListener('click', () => refreshCurrentPage());
    banner.append(label, button);
    main.prepend(banner);
  }

  async function refreshCurrentPage(url = window.location.href) {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}
    });
    const markup = await response.text();
    const parsed = new DOMParser().parseFromString(markup, 'text/html');
    const nextMain = parsed.querySelector(mainSelector);
    const nextAside = parsed.querySelector('body > aside');
    const oldMain = currentMain();
    const oldAside = document.querySelector('body > aside');
    if (!response.ok || !nextMain || !oldMain) {
      throw new Error('No se pudo actualizar esta sección. Recarga la página e inténtalo de nuevo.');
    }
    if (nextAside && oldAside) oldAside.replaceWith(nextAside);
    oldMain.replaceWith(nextMain);
    document.title = parsed.title || document.title;
    if (response.url) history.replaceState({}, '', response.url);
  }

  document.addEventListener('input', event => {
    const form = event.target.closest('main form');
    if (form) form.dataset.dirty = 'true';
  });
  document.addEventListener('change', event => {
    const form = event.target.closest('main form');
    if (form) form.dataset.dirty = 'true';
  });

  document.addEventListener('submit', async event => {
    const form = event.target.closest('main form');
    if (!form || demoMode || event.defaultPrevented || submitting) return;
    const action = form.querySelector('input[name="action"]')?.value || '';
    if (!action || action === 'logout' || action === 'login') return;

    event.preventDefault();
    submitting = true;
    setBusy(form, true);
    try {
      let payload;
      try {
        payload = event.submitter ? new FormData(form, event.submitter) : new FormData(form);
      } catch (_) {
        payload = new FormData(form);
        if (event.submitter?.name) payload.append(event.submitter.name, event.submitter.value);
      }
      const response = await fetch(form.getAttribute('action') || window.location.href, {
        method: 'POST',
        body: payload,
        credentials: 'same-origin',
        headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}
      });
      const markup = await response.text();
      const parsed = new DOMParser().parseFromString(markup, 'text/html');

      if (!response.ok) {
        const message = parsed.body?.innerText?.trim() || 'No se pudo guardar. Revisa los datos e inténtalo de nuevo.';
        showFormMessage(form, message.slice(0, 500));
        return;
      }

      const serverError = findFlashError(parsed);
      if (serverError) {
        showFormMessage(form, serverError);
        return;
      }

      const nextMain = parsed.querySelector(mainSelector);
      const nextAside = parsed.querySelector('body > aside');
      const oldMain = currentMain();
      const oldAside = document.querySelector('body > aside');
      if (!nextMain || !oldMain) {
        showFormMessage(form, 'La sesión pudo haber vencido. Inicia sesión nuevamente para continuar.');
        return;
      }
      if (nextAside && oldAside) oldAside.replaceWith(nextAside);
      oldMain.replaceWith(nextMain);
      document.title = parsed.title || document.title;
      if (response.url) history.replaceState({}, '', response.url);
      nextMain.setAttribute('aria-live', 'polite');
      nextMain.focus({preventScroll: true});
    } catch (_) {
      showFormMessage(form, 'No se pudo conectar. Tus datos siguen en el formulario; inténtalo nuevamente.');
    } finally {
      if (form.isConnected) setBusy(form, false);
      submitting = false;
    }
  });

  function pageHasUnsavedWork() {
    const main = currentMain();
    if (!main) return false;
    return Boolean(
      main.querySelector('details[open]')
      || main.querySelector('form[data-dirty="true"]')
      || main.contains(document.activeElement) && document.activeElement.matches('input, textarea, select')
    );
  }

  async function refreshAdminSummary() {
    if (demoMode || document.visibilityState !== 'visible' || submitting) return;
    try {
      const response = await fetch('api.php?action=admin_summary', {
        credentials: 'same-origin',
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
      });
      if (response.status === 401) return;
      if (!response.ok) return;
      const data = await response.json();
      if (submitting) return;
      if (!data.success || !data.summary) return;
      const summary = data.summary;
      const signature = JSON.stringify(summary);
      if (latestSummary === null) {
        latestSummary = signature;
        return;
      }
      if (signature === latestSummary) return;
      latestSummary = signature;
      if (pageHasUnsavedWork()) showNewDataBanner();
      else await refreshCurrentPage();
    } catch (_) {
      // La consulta periódica es auxiliar; el panel sigue funcionando sin ella.
    }
  }

  if (!demoMode) {
    refreshAdminSummary();
    window.setInterval(refreshAdminSummary, 30000);
  }
})();
