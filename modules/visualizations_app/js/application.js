(function interactiveApplications(Drupal, once) {
  const selector =
    '.interactive-application[data-launch], .interactive-application[data-preview]';
  const cleanups = new WeakMap();

  function attach(root) {
    const button = document.createElement('button');
    const status = document.createElement('div');
    const stage = document.createElement('div');
    const end = document.createElement('button');
    const { preview } = root.dataset;
    const label = preview
      ? Drupal.t('Open preview')
      : Drupal.t('Open application');
    button.type = 'button';
    end.type = 'button';
    button.textContent = label;
    button.className = 'button button--primary';
    button.setAttribute('aria-expanded', 'false');
    end.className = 'button';
    end.textContent = Drupal.t('Close and return');
    status.setAttribute('role', 'status');
    stage.hidden = true;
    root.append(button, status, stage);
    let request;
    function close() {
      if (request) request.abort();
      request = null;
      stage.replaceChildren();
      stage.hidden = true;
      button.textContent = label;
      button.setAttribute('aria-expanded', 'false');
      status.textContent = '';
    }
    end.addEventListener('click', () => {
      close();
      button.focus();
    });
    async function open() {
      if (request) {
        close();
        return;
      }
      const current = new AbortController();
      request = current;
      const { signal } = current;
      button.textContent = Drupal.t('Cancel loading');
      status.textContent = Drupal.t('Preparing the application…');
      try {
        let address = preview;
        let { proof } = root.dataset;
        if (!address) {
          const token = await fetch(Drupal.url('session/token'), {
            signal,
            mode: 'same-origin',
            cache: 'no-store',
          });
          if (!token.ok) throw new Error();
          const result = await fetch(root.dataset.launch, {
            method: 'POST',
            mode: 'same-origin',
            redirect: 'error',
            signal,
            headers: {
              'X-CSRF-Token': await token.text(),
              'X-Requested-With': 'XMLHttpRequest',
            },
          });
          if (!result.ok) throw new Error();
          const launch = await result.json();
          address = launch.url;
          proof = launch.proof;
        }
        if (signal.aborted) return;
        const url = new URL(address);
        const host = new URL(root.dataset.appOrigin);
        if (
          url.host.slice(49) !== host.host ||
          url.protocol !== host.protocol ||
          url.origin === window.location.origin ||
          !/^[a-f0-9]{48}\./.test(url.hostname) ||
          (url.protocol !== 'https:' &&
            !(url.protocol === 'http:' && url.hostname.endsWith('.localhost')))
        ) {
          throw new Error();
        }
        if (proof) {
          const grant = await fetch(new URL('/.session', url), {
            method: 'POST',
            body: proof,
            credentials: 'include',
            referrerPolicy: 'no-referrer',
            redirect: 'error',
            cache: 'no-store',
            signal,
          });
          if (grant.status !== 204) throw new Error();
        }
        const check = await fetch(url.href, {
          method: 'HEAD',
          credentials: proof ? 'include' : 'omit',
          referrerPolicy: 'no-referrer',
          redirect: 'error',
          cache: 'no-store',
          signal,
        });
        if (!check.ok || signal.aborted) throw new Error();
        const frame = document.createElement('iframe');
        frame.title = root.dataset.appTitle;
        frame.referrerPolicy = 'no-referrer';
        frame.setAttribute(
          'sandbox',
          'allow-scripts allow-same-origin allow-downloads',
        );
        frame.src = url.href;
        stage.hidden = false;
        stage.append(frame, end);
        button.setAttribute('aria-expanded', 'true');
        button.textContent = Drupal.t('Close application');
        status.textContent = Drupal.t(
          'Use Tab to enter the application. A second close button follows it.',
        );
      } catch (error) {
        if (signal.aborted) return;
        close();
        status.textContent = Drupal.t(
          'Unable to open the application. Reload the page or use the summary above.',
        );
      }
    }
    button.addEventListener('click', open);
    cleanups.set(root, () => {
      close();
      button.remove();
      status.remove();
      stage.remove();
    });
    if (preview) open();
  }

  Drupal.behaviors.interactiveApplications = {
    attach(context) {
      once('app-path', 'input[data-suggested-path]', context).forEach(
        (input) => {
          const use = document.createElement('button');
          use.type = 'button';
          use.className = 'button';
          use.textContent = Drupal.t('Use suggested path');
          use.addEventListener('click', () => {
            input.value = input.dataset.suggestedPath;
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.focus();
          });
          input.after(use);
        },
      );
      once('interactive-application', selector, context).forEach(attach);
    },
    detach(context, settings, trigger) {
      if (trigger !== 'unload') return;
      once
        .remove('interactive-application', selector, context)
        .forEach((root) => {
          cleanups.get(root)?.();
          cleanups.delete(root);
        });
    },
  };
})(Drupal, once);
