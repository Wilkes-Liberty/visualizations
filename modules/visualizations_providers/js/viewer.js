/**
 * @file
 * Activates only the requested report or local map and releases it on close.
 */

((Drupal, once, drupalSettings) => {
  const selector = '[data-public-viewer]';
  const instances = new WeakMap();
  const libraries = new Map();
  const paths = {
    leaflet: 'libraries/leaflet/dist/leaflet',
    maplibre: 'libraries/maplibre-gl/dist/maplibre-gl',
  };

  function reduceMotion() {
    return Boolean(
      window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches,
    );
  }

  // A site installed below the domain root needs its Drupal base directory.
  function local(path) {
    const url = new URL(
      drupalSettings.path.baseUrl + path,
      window.location.origin,
    );
    if (url.origin !== window.location.origin) {
      throw new Error('Local resources required.');
    }
    return url.href;
  }

  // Share downloads across placements, including concurrent activation.
  function sdk(kind) {
    const base = local(paths[kind]);
    const load = (type) => {
      const url = base + (type === 'link' ? '.css' : '.js');
      if (!libraries.has(url)) {
        const element = document.createElement(type);
        if (type === 'link') {
          element.rel = 'stylesheet';
          element.href = url;
        } else {
          element.src = url;
        }
        const resource = new Promise((resolve, reject) => {
          element.onload = resolve;
          element.onerror = reject;
          document.head.append(element);
        }).catch((error) => {
          libraries.delete(url);
          element.remove();
          throw error;
        });
        libraries.set(url, resource);
      }
      return libraries.get(url);
    };
    return Promise.all([load('link'), load('script')]);
  }

  function targets(context) {
    return context.matches?.(selector)
      ? [context, ...context.querySelectorAll(selector)]
      : selector;
  }

  function reportUrl(kind, source) {
    if (
      kind === 'tableau' &&
      /^https:\/\/public\.tableau\.com\/views\/[\w-]{1,200}\/[\w-]{1,200}$/.test(
        source,
      )
    ) {
      return `${source}?:embed=yes&:showVizHome=no`;
    }
    if (
      kind === 'powerbi' &&
      /^https:\/\/app\.powerbi\.com\/view\?r=[\w-]{16,1024}={0,2}$/.test(source)
    ) {
      return source;
    }
    throw new Error('Unsupported report.');
  }

  function activate(element) {
    const data = element.dataset;
    const kind = data.publicViewer;
    const button = element.querySelector('button');
    const stage = element.querySelector('.public-visualization__stage');
    const status = element.querySelector('[role="status"]');
    if (!button || !stage || !status) {
      return;
    }
    const label = button.textContent;
    let map;
    let session;
    let resize;
    function releaseMap(instance) {
      if (!instance) {
        return;
      }
      if (typeof instance.stop === 'function') {
        instance.stop();
      }
      const canvas =
        typeof instance.getCanvas === 'function' ? instance.getCanvas() : null;
      const gl =
        canvas?.getContext?.('webgl2') || canvas?.getContext?.('webgl');
      gl?.getExtension?.('WEBGL_lose_context')?.loseContext();
      instance.remove();
    }
    // Leaflet and MapLibre keep drawing while the stage size changes. Drop the
    // observer before removing the map so a detached placement cannot resize.
    function watch(container, instance) {
      const Observer = window.ResizeObserver;
      if (typeof Observer !== 'function') {
        return;
      }
      resize = new Observer(() => {
        if (typeof instance.invalidateSize === 'function') {
          instance.invalidateSize();
        }
        else if (typeof instance.resize === 'function') {
          instance.resize();
        }
      });
      resize.observe(container);
    }
    function close() {
      resize?.disconnect();
      resize = null;
      session = null;
      if (map) {
        releaseMap(map);
        map = null;
      }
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
        if (session === current) {
          // Closing the stage can drop focus into the document. Put it back
          // on this control when the visitor was already in the placement.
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
        }
      };
      status.textContent = '';
      button.textContent = Drupal.t('Close interactive view');
      button.setAttribute('aria-expanded', 'true');
      stage.hidden = false;
      try {
        if (kind === 'tableau' || kind === 'powerbi') {
          const frame = document.createElement('iframe');
          frame.title = data.title;
          frame.referrerPolicy = 'no-referrer';
          frame.setAttribute('sandbox', 'allow-scripts allow-same-origin');
          frame.src = reportUrl(kind, data.source);
          stage.append(frame);
          return;
        }
        if (
          !['leaflet', 'maplibre'].includes(kind) ||
          !/^\/tiles(?:\/[\w-]{1,64}){1,4}$/.test(data.tiles)
        ) {
          throw new Error('Unsupported map.');
        }
        const lat = Number(data.latitude);
        const lng = Number(data.longitude);
        const zoom = Number(data.zoom);
        const validPosition =
          Math.abs(lat) <= 85 &&
          Math.abs(lng) <= 180 &&
          Number.isInteger(zoom) &&
          zoom >= 0 &&
          zoom <= 18;
        if (!validPosition) {
          throw new Error('Invalid map position.');
        }
        status.textContent = Drupal.t('Loading map…');
        await sdk(kind);
        if (session !== current) {
          return;
        }
        const tiles = `${local(data.tiles.slice(1))}/{z}/{x}/{y}.png`;
        const canvas = document.createElement('div');
        canvas.className = 'public-visualization__canvas';
        canvas.setAttribute('role', 'region');
        canvas.setAttribute('aria-label', data.title);
        stage.append(canvas);
        if (kind === 'leaflet') {
          map = window.L.map(canvas, {
            scrollWheelZoom: false,
            fadeAnimation: !reduceMotion(),
            zoomAnimation: !reduceMotion(),
            markerZoomAnimation: !reduceMotion(),
          });
          map.setView([lat, lng], zoom);
          window.L.tileLayer(tiles, { maxZoom: 18 })
            .on('tileerror', fail)
            .addTo(map);
          watch(canvas, map);
        } else {
          const api = window.maplibregl;
          map = new api.Map({
            container: canvas,
            center: [lng, lat],
            zoom,
            maxZoom: 18,
            scrollZoom: false,
            fadeDuration: reduceMotion() ? 0 : 300,
            style: {
              version: 8,
              sources: {
                base: { type: 'raster', tiles: [tiles], tileSize: 256 },
              },
              layers: [{ id: 'base', type: 'raster', source: 'base' }],
            },
          });
          map.on('error', fail);
          map.addControl(new api.NavigationControl());
          watch(canvas, map);
        }
        if (session === current) {
          status.textContent = '';
        }
      } catch {
        fail();
      }
    }
    instances.set(element, () => {
      close();
      button.removeEventListener('click', toggle);
      button.hidden = true;
    });
    button.addEventListener('click', toggle);
    button.hidden = false;
  }

  Drupal.behaviors.publicVisualizations = {
    attach(context) {
      once('public-visualizations', targets(context), context).forEach(
        activate,
      );
    },
    detach(context, settings, trigger) {
      if (trigger === 'unload') {
        once
          .remove('public-visualizations', targets(context), context)
          .forEach((element) => {
            const dispose = instances.get(element);
            if (dispose) {
              dispose();
              instances.delete(element);
            }
          });
      }
    },
  };
})(Drupal, once, drupalSettings);
