/**
 * @file
 * Exercises visitor activation without network access or vendor SDK files.
 */

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(
  new URL('../../js/viewer.js', import.meta.url),
  'utf8',
);

function element(type, document) {
  const node = {
    type,
    children: [],
    hidden: true,
    textContent: 'Open',
    setAttribute(name, value) {
      this[name] = value;
    },
    remove() {
      this.removed = true;
    },
    append(child) {
      this.children.push(child);
    },
    replaceChildren() {
      this.children = [];
    },
    contains(other) {
      return (
        other === this ||
        this.children.some((child) => child === other || child.contains?.(other))
      );
    },
    focus() {
      document.activeElement = this;
    },
    addEventListener(name, callback) {
      this[name] = callback;
    },
    removeEventListener(name, callback) {
      if (callback === this[name]) {
        delete this[name];
      }
    },
  };
  return node;
}

function setup() {
  const observers = { active: 0 };
  const Drupal = { behaviors: {}, t: (text) => text };
  const once = (key, selector, context) => [context];
  once.remove = once;
  const document = {
    activeElement: null,
    body: { type: 'body', children: [], contains() { return false; } },
  };
  document.head = element('head', document);
  document.createElement = (type) => element(type, document);
  document.activeElement = document.body;
  const window = {
    location: { origin: 'https://example.org' },
    matchMedia: () => ({ matches: false }),
    document,
    ResizeObserver: class {
      constructor() {
        observers.active += 1;
      }

      observe() {}

      disconnect() {
        observers.active -= 1;
      }
    },
  };
  vm.runInNewContext(source, {
    window,
    Drupal,
    URL,
    once,
    document,
    drupalSettings: { path: { baseUrl: '/site/' } },
  });
  const behavior = Drupal.behaviors.publicVisualizations;
  return {
    head: document.head,
    window,
    document,
    observers,
    add(kind, url) {
      const button = element('button', document);
      const stage = element('div', document);
      const status = element('p', document);
      const targets = {
        button,
        '.public-visualization__stage': stage,
        '[role="status"]': status,
      };
      const viewer = {
        dataset: {
          title: 'Survey',
          publicViewer: kind,
          source: url,
          tiles: '/tiles/base',
          latitude: '45',
          longitude: '-123',
          zoom: '8',
        },
        querySelector: (selector) => targets[selector],
        contains: (other) =>
          other === viewer ||
          button.contains(other) ||
          stage.contains(other) ||
          status.contains(other),
      };
      behavior.attach(viewer);
      return {
        button,
        stage,
        status,
        viewer,
        detach: () => behavior.detach(viewer, {}, 'unload'),
      };
    },
  };
}

test('both report providers wait for consent and release their frames', async () => {
  const { add, head } = setup();
  for (const [kind, url] of [
    ['tableau', 'https://public.tableau.com/views/Book/View'],
    ['powerbi', 'https://app.powerbi.com/view?r=0123456789abcdef'],
  ]) {
    const { button, stage, detach } = add(kind, url);
    assert.equal(stage.children.length, 0);
    assert.equal(button.hidden, false);
    await button.click();
    const [frame] = stage.children;
    assert.equal(frame.type, 'iframe');
    assert.equal(frame.title, 'Survey');
    assert.equal(
      frame.src,
      kind === 'tableau' ? url + '?:embed=yes&:showVizHome=no' : url,
    );
    assert.equal(frame.referrerPolicy, 'no-referrer');
    assert.equal(frame.sandbox, 'allow-scripts allow-same-origin');
    assert.equal(button['aria-expanded'], 'true');
    await button.click();
    assert.equal(stage.children.length, 0);
    assert.equal(button['aria-expanded'], 'false');
    await button.click();
    detach();
    assert.equal(stage.children.length, 0);
    assert.equal(button.click, undefined);
  }
  assert.deepEqual(head.children, []);
});

test('invalid report destinations and unknown engines fail closed', async () => {
  const { head, add } = setup();
  for (const kind of ['tableau', 'powerbi', 'unknown']) {
    const { button, stage, status } = add(kind, 'https://example.org/redirect');
    await button.click();
    assert.equal(stage.children.length, 0);
    assert.match(status.textContent, /unavailable/);
  }
  assert.deepEqual(head.children, []);
});

test('Leaflet loads once and never revives a closed placement', async () => {
  const { head, add, window } = setup();
  let removed = 0;
  let onError;
  let center;
  let tiles;
  window.L = {
    map: () => ({
      setView(value) {
        center = [...value];
      },
      remove() {
        removed += 1;
      },
    }),
    tileLayer(url) {
      tiles = url;
      return {
        on(name, callback) {
          assert.equal(name, 'tileerror');
          onError = callback;
          return { addTo() {} };
        },
      };
    },
  };
  const first = add('leaflet');
  const second = add('leaflet');
  assert.deepEqual(head.children, []);
  const opening = [first.button.click(), second.button.click()];
  assert.equal(head.children.length, 2);
  assert.equal(
    head.children[1].src,
    'https://example.org/site/libraries/leaflet/dist/leaflet.js',
  );
  await first.button.click();
  head.children.forEach((asset) => asset.onload());
  await Promise.all(opening);
  assert.equal(first.stage.children.length, 0);
  assert.equal(second.stage.children.length, 1);
  assert.deepEqual(center, [45, -123]);
  assert.equal(tiles, 'https://example.org/site/tiles/base/{z}/{x}/{y}.png');
  onError();
  assert.equal(removed, 1);
  assert.equal(second.stage.children.length, 0);
  assert.match(second.status.textContent, /unavailable/);
});

test('MapLibre uses longitude first, local raster tiles and cleanup', async () => {
  const { head, add, window } = setup();
  let options;
  let removed = false;
  let lost = false;
  let stopped = false;
  window.maplibregl = {
    Map: class {
      constructor(settings) {
        options = settings;
        this.worker = {
          terminated: false,
          terminate() {
            this.terminated = true;
          },
        };
      }

      on() {}

      addControl() {}

      stop() {
        stopped = true;
      }

      getCanvas() {
        return {
          getContext() {
            return {
              getExtension() {
                return {
                  loseContext() {
                    lost = true;
                  },
                };
              },
            };
          },
        };
      }

      remove() {
        this.worker.terminate();
        removed = true;
      }
    },
    NavigationControl: class {},
  };
  const map = add('maplibre');
  assert.deepEqual(head.children, []);
  const opening = map.button.click();
  assert.equal(
    head.children[0].href,
    'https://example.org/site/libraries/maplibre-gl/dist/maplibre-gl.css',
  );
  head.children.forEach((asset) => asset.onload());
  await opening;
  assert.deepEqual([...options.center], [-123, 45]);
  assert.equal(
    options.style.sources.base.tiles[0],
    'https://example.org/site/tiles/base/{z}/{x}/{y}.png',
  );
  map.detach();
  assert.equal(stopped, true);
  assert.equal(lost, true);
  assert.equal(removed, true);
});

test('reduced motion disables Leaflet and MapLibre animation', async () => {
  const { add, head, window } = setup();
  window.matchMedia = () => ({ matches: true });
  let leafletOptions;
  let maplibreOptions;
  window.L = {
    map: (element, options) => {
      leafletOptions = options;
      return { setView() {}, remove() {} };
    },
    tileLayer: () => ({ on: () => ({ addTo() {} }) }),
  };
  window.maplibregl = {
    Map: class {
      constructor(settings) {
        maplibreOptions = settings;
      }

      on() {}

      addControl() {}

      remove() {}
    },
    NavigationControl: class {},
  };
  const leaflet = add('leaflet');
  const maplibre = add('maplibre');
  const opening = [leaflet.button.click(), maplibre.button.click()];
  head.children.forEach((asset) => asset.onload());
  await Promise.all(opening);
  assert.equal(leafletOptions.fadeAnimation, false);
  assert.equal(leafletOptions.zoomAnimation, false);
  assert.equal(maplibreOptions.fadeDuration, 0);
});

test('unavailable SDK leaves the alternative and a status message', async () => {
  const { add, head } = setup();
  const map = add('maplibre');
  const opening = map.button.click();
  head.children[1].onerror();
  await opening;
  assert.equal(map.stage.hidden, true);
  assert.match(map.status.textContent, /unavailable/);
});

test('pages without placements never request SDKs or open frames', () => {
  const { head } = setup();
  assert.deepEqual(head.children, []);
});

test('mixed placements load each library once and ignore unused engines', async () => {
  const { add, head, window } = setup();
  window.L = {
    map: () => ({ setView() {}, remove() {} }),
    tileLayer: () => ({ on: () => ({ addTo() {} }) }),
  };
  window.maplibregl = {
    Map: class {
      constructor() {}

      on() {}

      addControl() {}

      remove() {}
    },
    NavigationControl: class {},
  };
  const leaflet = add('leaflet');
  const maplibre = add('maplibre');
  const report = add('tableau', 'https://public.tableau.com/views/Book/View');
  const idle = add('leaflet');
  assert.deepEqual(head.children, []);
  const opening = [
    leaflet.button.click(),
    maplibre.button.click(),
    report.button.click(),
  ];
  assert.equal(head.children.length, 4);
  head.children.forEach((asset) => asset.onload());
  await Promise.all(opening);
  assert.equal(leaflet.stage.children.length, 1);
  assert.equal(maplibre.stage.children.length, 1);
  assert.equal(report.stage.children[0].type, 'iframe');
  assert.equal(idle.stage.children.length, 0);
  const again = idle.button.click();
  assert.equal(head.children.length, 4);
  await again;
  leaflet.detach();
  maplibre.detach();
  report.detach();
  idle.detach();
  assert.equal(leaflet.stage.children.length, 0);
  assert.equal(maplibre.stage.children.length, 0);
  assert.equal(report.stage.children.length, 0);
});

test('AJAX replacement releases handlers and a later attach works once', async () => {
  const { add, head, window } = setup();
  let removed = 0;
  window.L = {
    map: () => ({
      setView() {},
      remove() {
        removed += 1;
      },
    }),
    tileLayer: () => ({ on: () => ({ addTo() {} }) }),
  };
  const first = add('leaflet');
  const opening = first.button.click();
  head.children.forEach((asset) => asset.onload());
  await opening;
  assert.equal(first.stage.children.length, 1);
  first.detach();
  assert.equal(removed, 1);
  assert.equal(first.button.click, undefined);
  const second = add('leaflet');
  const retry = second.button.click();
  assert.equal(head.children.length, 2);
  await retry;
  assert.equal(second.stage.children.length, 1);
  second.detach();
  assert.equal(removed, 2);
});

test('retry shares a new stylesheet and keeps the loaded script', async () => {
  const { add, head, window } = setup();
  window.L = {
    map: () => ({ setView() {}, remove() {} }),
    tileLayer: () => ({ on: () => ({ addTo() {} }) }),
  };
  const first = add('leaflet');
  const second = add('leaflet');
  const opening = first.button.click();
  head.children[1].onload();
  head.children[0].onerror();
  await opening;
  assert.match(first.status.textContent, /unavailable/);
  const retry = [first.button.click(), second.button.click()];
  assert.equal(head.children[0].removed, true);
  assert.equal(head.children.length, 3);
  assert.equal(head.children[2].href, head.children[0].href);
  head.children[2].onload();
  await Promise.all(retry);
  assert.equal(first.stage.children.length, 1);
  assert.equal(second.stage.children.length, 1);
});

test('a failed library keeps the alternative and restores keyboard focus', async () => {
  const { add, head, document, window } = setup();
  let onError;
  window.L = {
    map: () => ({
      setView() {},
      remove() {},
      invalidateSize() {},
    }),
    tileLayer: () => ({
      on(name, callback) {
        onError = callback;
        return { addTo() {} };
      },
    }),
  };
  const map = add('leaflet');
  const opening = map.button.click();
  head.children.forEach((asset) => asset.onload());
  await opening;
  map.button.focus();
  document.activeElement = map.stage.children[0];
  onError();
  assert.equal(map.stage.children.length, 0);
  assert.match(map.status.textContent, /unavailable/);
  assert.equal(document.activeElement, map.button);
  const retry = map.button.click();
  await retry;
  assert.equal(map.stage.children.length, 1);

  const other = add('leaflet');
  const second = other.button.click();
  await second;
  document.activeElement = document.body;
  onError();
  assert.equal(document.activeElement, document.body);
  assert.match(other.status.textContent, /unavailable/);
});

test('detach releases resize observers so a later control still fires once', async () => {
  const { add, head, window, observers } = setup();
  let resized = 0;
  window.L = {
    map: () => ({
      setView() {},
      remove() {},
      invalidateSize() {
        resized += 1;
      },
    }),
    tileLayer: () => ({ on: () => ({ addTo() {} }) }),
  };
  const first = add('leaflet');
  const opening = first.button.click();
  head.children.forEach((asset) => asset.onload());
  await opening;
  assert.equal(observers.active, 1);
  first.detach();
  assert.equal(observers.active, 0);
  const second = add('leaflet');
  let clicks = 0;
  const original = second.button.click;
  second.button.click = async function click() {
    clicks += 1;
    return original.call(this);
  };
  await second.button.click();
  assert.equal(clicks, 1);
  assert.equal(second.stage.children.length, 1);
  second.detach();
  assert.equal(observers.active, 0);
});
