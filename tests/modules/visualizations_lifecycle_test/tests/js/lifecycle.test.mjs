/**
 * @file
 * Exercises the local example providers without Drupal or a browser.
 */

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const root = new URL('../../js/', import.meta.url);
const common = readFileSync(new URL('common.js', root), 'utf8');
const alpha = readFileSync(new URL('alpha.js', root), 'utf8');
const beta = readFileSync(new URL('beta.js', root), 'utf8');
const alphaEngine = readFileSync(new URL('alpha-engine.js', root), 'utf8');
const betaEngine = readFileSync(new URL('beta-engine.js', root), 'utf8');

function element(type, document) {
  return {
    type,
    children: [],
    hidden: true,
    textContent: type === 'button' ? 'Open' : '',
    dataset: {},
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
    querySelector() {
      return null;
    },
    querySelectorAll() {
      return [];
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
}

function setup() {
  const Drupal = { behaviors: {}, t: (text) => text };
  const seen = new WeakMap();
  const once = (id, selector, context) => {
    const elements = Array.isArray(selector) ? selector : [context];
    return elements.filter((element) => {
      const keys = seen.get(element) || new Set();
      if (keys.has(id)) {
        return false;
      }
      keys.add(id);
      seen.set(element, keys);
      return true;
    });
  };
  once.remove = (id, selector, context) => {
    const elements = Array.isArray(selector) ? selector : [context];
    return elements.filter((element) => {
      const keys = seen.get(element);
      if (!keys?.has(id)) {
        return false;
      }
      keys.delete(id);
      return true;
    });
  };
  const document = {
    activeElement: null,
    body: { type: 'body', children: [], contains() { return false; } },
  };
  document.head = element('head', document);
  document.createElement = (type) => element(type, document);
  document.activeElement = document.body;
  const observers = { active: 0 };
  const frames = { active: 0 };
  const window = {
    location: { origin: 'https://example.org' },
    matchMedia: () => ({ matches: false }),
    document,
    requestAnimationFrame() {
      frames.active += 1;
      return frames.active;
    },
    cancelAnimationFrame() {
      frames.active = Math.max(0, frames.active - 1);
    },
    IntersectionObserver: class {
      constructor() {
        observers.active += 1;
      }

      observe() {}

      disconnect() {
        observers.active -= 1;
      }
    },
  };
  const sandbox = {
    window,
    Drupal,
    URL,
    once,
    document,
    drupalSettings: { path: { baseUrl: '/site/' } },
  };
  vm.runInNewContext(common + alpha + beta, sandbox);
  function installEngine(kind) {
    vm.runInNewContext(kind === 'alpha' ? alphaEngine : betaEngine, sandbox);
  }
  return {
    head: document.head,
    window,
    document,
    Drupal,
    observers,
    frames,
    stats: () => Drupal.visualizationsLifecycle.stats(),
    add(kind, loading = 'request') {
      const button = element('button', document);
      const stage = element('div', document);
      const status = element('p', document);
      const viewer = {
        dataset: {
          lifecycleViewer: kind,
          engine: `/modules/${kind}-engine.js`,
          title: kind,
          loading,
        },
        querySelector(selector) {
          return {
            button,
            '.lifecycle-visualization__stage': stage,
            '[role="status"]': status,
          }[selector];
        },
        contains(other) {
          return (
            other === viewer ||
            button.contains(other) ||
            stage.contains(other) ||
            status.contains(other)
          );
        },
      };
      const name = `visualizationsLifecycle${kind[0].toUpperCase()}${kind.slice(1)}`;
      Drupal.behaviors[name].attach(viewer);
      return {
        button,
        stage,
        status,
        viewer,
        detach: () => Drupal.behaviors[name].detach(viewer, {}, 'unload'),
      };
    },
    load(kind) {
      installEngine(kind);
      document.head.children.forEach((asset) => {
        if (asset.src?.includes(`${kind}-engine.js`) && asset.onload) {
          asset.onload();
        }
      });
    },
    fail(kind) {
      document.head.children.forEach((asset) => {
        if (asset.src?.includes(`${kind}-engine.js`) && asset.onerror) {
          asset.onerror();
        }
      });
    },
  };
}

test('pages without placements never request an engine', () => {
  const { head } = setup();
  assert.deepEqual(head.children, []);
});

test('repeated and mixed placements load each engine once', async () => {
  const { add, load, head, stats } = setup();
  const first = add('alpha');
  const second = add('alpha');
  const other = add('beta');
  assert.deepEqual(head.children, []);
  const opening = [first.button.click(), second.button.click(), other.button.click()];
  assert.equal(head.children.length, 2);
  load('alpha');
  load('beta');
  await Promise.all(opening);
  assert.equal(first.stage.children.length, 1);
  assert.equal(second.stage.children.length, 1);
  assert.equal(other.stage.children.length, 1);
  assert.equal(first.stage.children[0].textContent, 'Alpha');
  assert.equal(other.stage.children[0].textContent, 'Beta');
  const counts = stats();
  assert.equal(counts.alpha.engines, 2);
  assert.equal(counts.beta.engines, 1);
  const idle = add('alpha');
  const again = idle.button.click();
  assert.equal(head.children.length, 2);
  await again;
  assert.equal(idle.stage.children.length, 1);
});

test('immediate loading is a placement override and still shares the engine', async () => {
  const { add, load, head } = setup();
  const auto = add('alpha', 'immediate');
  const requested = add('alpha');
  assert.equal(head.children.length, 1);
  load('alpha');
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(auto.status.textContent, '');
  assert.equal(auto.stage.children.length, 1);
  assert.equal(requested.stage.children.length, 0);
  const opening = requested.button.click();
  assert.equal(head.children.length, 1);
  await opening;
  assert.equal(requested.stage.children.length, 1);
});

test('AJAX replace releases observers and frames; remaining control fires once', async () => {
  const { add, load, observers, stats } = setup();
  const alpha = add('alpha');
  const beta = add('beta');
  const opening = [alpha.button.click(), beta.button.click()];
  load('alpha');
  load('beta');
  await Promise.all(opening);
  assert.equal(observers.active, 2);
  assert.equal(stats().alpha.listeners, 1);
  alpha.detach();
  assert.equal(observers.active, 1);
  assert.equal(stats().alpha.listeners, 0);
  assert.equal(stats().alpha.frames, 0);
  assert.equal(stats().alpha.engines, 0);
  assert.equal(stats().beta.listeners, 1);
  assert.equal(alpha.button.click, undefined);
  let clicks = 0;
  const original = beta.button.click;
  beta.button.click = async function click() {
    clicks += 1;
    return original.call(this);
  };
  await beta.button.click();
  assert.equal(clicks, 1);
  assert.equal(beta.stage.children.length, 0);
  await beta.button.click();
  assert.equal(clicks, 2);
  assert.equal(beta.stage.children.length, 1);
  const replacement = add('alpha');
  const retry = replacement.button.click();
  await retry;
  assert.equal(replacement.stage.children.length, 1);
  replacement.detach();
  beta.detach();
  assert.equal(observers.active, 0);
  assert.equal(stats().beta.frames, 0);
});

test('a failed engine keeps the alternative and restores keyboard focus', async () => {
  const { add, fail, load, document, stats } = setup();
  const map = add('alpha');
  const opening = map.button.click();
  map.button.focus();
  fail('alpha');
  await opening;
  assert.equal(map.stage.children.length, 0);
  assert.match(map.status.textContent, /unavailable/);
  assert.equal(document.activeElement, map.button);
  const retry = map.button.click();
  load('alpha');
  await retry;
  assert.equal(map.stage.children.length, 1);
  assert.equal(stats().alpha.engines, 1);

  const other = add('beta');
  const second = other.button.click();
  document.activeElement = document.body;
  fail('beta');
  await second;
  assert.equal(document.activeElement, document.body);
  assert.match(other.status.textContent, /unavailable/);
});
