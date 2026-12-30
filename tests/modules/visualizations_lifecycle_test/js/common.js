/**
 * @file
 * Shared once() attach and detach for the local lifecycle example providers.
 */

((Drupal, once, drupalSettings) => {
  const engines = new Map();
  const stats = {
    alpha: { listeners: 0, observers: 0, frames: 0, engines: 0 },
    beta: { listeners: 0, observers: 0, frames: 0, engines: 0 },
  };

  Drupal.visualizationsLifecycle = {
    stats() {
      return {
        alpha: { ...stats.alpha },
        beta: { ...stats.beta },
      };
    },
  };

  function reduceMotion() {
    return Boolean(
      window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches,
    );
  }

  function local(path) {
    const url = new URL(
      path.startsWith('/') ? path : drupalSettings.path.baseUrl + path,
      window.location.origin,
    );
    if (url.origin !== window.location.origin) {
      throw new Error('Local resources required.');
    }
    return url.href;
  }

  // Share engine downloads across placements, including concurrent clicks.
  function loadEngine(kind, src) {
    const url = local(src);
    if (!engines.has(url)) {
      const script = document.createElement('script');
      script.src = url;
      const resource = new Promise((resolve, reject) => {
        script.onload = () => {
          resolve(window.visualizationsLifecycleEngines?.[kind]);
        };
        script.onerror = reject;
        document.head.append(script);
      }).catch((error) => {
        engines.delete(url);
        script.remove();
        throw error;
      });
      engines.set(url, resource);
    }
    return engines.get(url);
  }

  function targets(selector, context) {
    return context.matches?.(selector)
      ? [context, ...context.querySelectorAll(selector)]
      : selector;
  }

  function activate(kind, element) {
    const button = element.querySelector('button');
    const stage = element.querySelector('.lifecycle-visualization__stage');
    const status = element.querySelector('[role="status"]');
    if (!button || !stage || !status) {
      return;
    }
    const counts = stats[kind];
    const label = button.textContent;
    let session;
    let observer;
    let stopEngine;

    function close() {
      if (observer) {
        observer.disconnect();
        counts.observers -= 1;
        observer = null;
      }
      if (stopEngine) {
        stopEngine();
        stopEngine = null;
        counts.engines -= 1;
      }
      session = null;
      stage.replaceChildren();
      stage.hidden = true;
      status.textContent = '';
      button.textContent = label;
      button.setAttribute('aria-expanded', 'false');
    }

    async function toggle() {
      if (session) {
        close();
        return;
      }
      const current = {};
      session = current;
      const fail = () => {
        if (session !== current) {
          return;
        }
        const restore =
          document.activeElement === button ||
          element.contains(document.activeElement);
        close();
        status.textContent = Drupal.t(
          'The view is unavailable. Please use the text alternative.',
        );
        if (restore) {
          button.focus();
        }
      };
      status.textContent = '';
      button.textContent = Drupal.t('Close interactive view');
      button.setAttribute('aria-expanded', 'true');
      stage.hidden = false;
      try {
        const api = await loadEngine(kind, element.dataset.engine);
        if (session !== current) {
          return;
        }
        if (typeof api?.start !== 'function') {
          throw new Error('Unsupported engine.');
        }
        stopEngine = api.start(stage, reduceMotion(), counts);
        counts.engines += 1;
        const Observer = window.IntersectionObserver;
        if (typeof Observer === 'function') {
          observer = new Observer(() => {});
          observer.observe(stage);
          counts.observers += 1;
        }
      } catch {
        fail();
      }
    }

    counts.listeners += 1;
    button.addEventListener('click', toggle);
    button.hidden = false;
    if (element.dataset.loading === 'immediate') {
      toggle();
    }
    return () => {
      close();
      button.removeEventListener('click', toggle);
      counts.listeners -= 1;
      button.hidden = true;
    };
  }

  Drupal.visualizationsLifecycle.register = (kind) => {
    const selector = `[data-lifecycle-viewer="${kind}"]`;
    const id = `visualizations-lifecycle-${kind}`;
    const instances = new WeakMap();
    const name = `visualizationsLifecycle${kind[0].toUpperCase()}${kind.slice(1)}`;
    Drupal.behaviors[name] = {
      attach(context) {
        once(id, targets(selector, context), context).forEach((element) => {
          const dispose = activate(kind, element);
          if (dispose) {
            instances.set(element, dispose);
          }
        });
      },
      detach(context, settings, trigger) {
        if (trigger !== 'unload') {
          return;
        }
        once
          .remove(id, targets(selector, context), context)
          .forEach((element) => {
            const dispose = instances.get(element);
            if (dispose) {
              dispose();
              instances.delete(element);
            }
          });
      },
    };
  };
})(Drupal, once, drupalSettings);
