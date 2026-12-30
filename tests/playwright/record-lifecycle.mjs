/**
 * @file
 * Measures loading, repeated use and AJAX teardown on a disposable Drupal site.
 */

import { chromium, expect } from '@playwright/test';
import { readFileSync, writeFileSync } from 'node:fs';

const routesFile = process.env.PLAYWRIGHT_ROUTES;
const baseURL = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8888';
if (!routesFile) {
  throw new Error('Set PLAYWRIGHT_ROUTES to the lab playwright-routes.json file.');
}
const routes = JSON.parse(readFileSync(routesFile, 'utf8'));
const pages = {
  zero: routes.trail,
  single: routes.leaflet,
  repeated: routes.repeated,
  mixed: routes.mixed,
  replacements: routes.replacements,
};

// Install before navigation. Chromium does not include these entry types in
// performance.getEntriesByType(). A missing API differs from a zero reading.
function observe() {
  const collectors = {};
  for (const type of ['layout-shift', 'longtask']) {
    if (PerformanceObserver.supportedEntryTypes.includes(type)) {
      const entries = [];
      const observer = new PerformanceObserver((list) => {
        entries.push(...list.getEntries());
      });
      observer.observe({ type, buffered: true });
      collectors[type] = () => {
        entries.push(...observer.takeRecords());
        return entries;
      };
    }
  }
  window.readPlacementMetrics = () => ({
    layoutShift: collectors['layout-shift']?.()
      .filter((entry) => !entry.hadRecentInput)
      .reduce((sum, entry) => sum + entry.value, 0) ?? null,
    longTasks: collectors.longtask?.().map((entry) => entry.duration) ?? null,
  });
}

async function measure(page, client) {
  await client.send('HeapProfiler.collectGarbage');
  const { usedSize } = await client.send('Runtime.getHeapUsage');
  const usage = await page.evaluate(() => {
    const resources = performance.getEntriesByType('resource');
    const documentEntry = performance.getEntriesByType('navigation')[0];
    const viewers = resources.filter((entry) =>
      /leaflet|maplibre|visualizations_providers\/js\/viewer|visualizations_lifecycle_test\/js\//.test(entry.name),
    );
    return {
      ...window.readPlacementMetrics(),
      resources: resources.length,
      viewerAssets: viewers.map((entry) => new URL(entry.name).pathname),
      // transferSize already includes the encoded body. A cached hit can be 0.
      transferredBytes: resources.reduce(
        (sum, entry) => sum + entry.transferSize,
        documentEntry.transferSize,
      ),
      placements: window.Drupal?.visualizationsLifecycle?.stats() ?? null,
    };
  });
  return { ...usage, heapBytes: usedSize };
}

async function cycleMaps(page) {
  const open = page.getByRole('button', { name: 'Open interactive map' });
  const count = await open.count();
  expect(count).toBeGreaterThan(0);
  for (let index = 0; index < count; index += 1) {
    await open.first().click();
    await expect(page.locator('.public-visualization__canvas')).toHaveCount(index + 1);
  }
  for (let index = 0; index < count; index += 1) {
    await page.getByRole('button', { name: 'Close interactive view' }).first().click();
  }
  await expect(page.locator('.public-visualization__canvas')).toHaveCount(0);
}

async function replace(page) {
  for (const kind of ['Alpha', 'Beta']) {
    await page.getByRole('button', { name: 'Open ' + kind + ' view' }).click();
  }
  const canvases = page.locator('.lifecycle-visualization__canvas');
  await expect(canvases).toHaveCount(2);
  await page.getByRole('button', { name: 'Replace alpha' }).click();
  await expect(page.getByRole('button', { name: 'Open Alpha view' })).toBeVisible();
  await expect(canvases).toHaveCount(1);
  await page.getByRole('button', { name: 'Remove beta' }).click();
  await expect(canvases).toHaveCount(0);
  await page.getByRole('button', { name: 'Reattach beta' }).click();
  await expect(page.getByRole('button', { name: 'Open Beta view' })).toBeVisible();
}

async function run(browser, name, path) {
  if (!path) {
    throw new Error('Missing fixture for ' + name + '. Prepare the lab again.');
  }
  const page = await browser.newPage({ baseURL });
  const client = await page.context().newCDPSession(page);
  await page.addInitScript(observe);
  const result = {};
  for (const pass of ['cold', 'warm']) {
    await page.goto(path, { waitUntil: 'networkidle' });
    const before = await measure(page, client);
    if (['single', 'repeated', 'mixed'].includes(name)) {
      const credits = page.locator('a[href="https://example.org/districts"][rel="noreferrer"]');
      await expect(credits).toHaveCount(name === 'single' ? 1 : 2);
    }
    const cycles = name === 'zero' ? 0 : 5;
    for (let iteration = 0; iteration < cycles; iteration += 1) {
      if (name === 'replacements') {
        await replace(page);
      }
      else {
        await cycleMaps(page);
      }
    }
    await page.waitForLoadState('networkidle');
    const after = await measure(page, client);
    if (name === 'replacements') {
      expect(after.placements).toEqual(before.placements);
    }
    else if (name === 'zero') {
      expect(after.viewerAssets).toEqual([]);
    }
    else {
      const engines = after.viewerAssets.filter((url) => /\/(leaflet|maplibre-gl)\.js$/.test(url));
      expect(engines).toHaveLength(name === 'mixed' ? 2 : 1);
      expect(new Set(engines).size).toBe(engines.length);
    }
    result[pass] = { before, after, cycles, heapDeltaBytes: after.heapBytes - before.heapBytes };
  }
  await page.close();
  return result;
}

const browser = await chromium.launch({
  executablePath: process.env.PLAYWRIGHT_EXECUTABLE_PATH,
  channel: process.env.PLAYWRIGHT_CHANNEL || undefined,
  headless: true,
});
const report = { revision: process.env.RECORD_REVISION || '', pages: {} };
try {
  for (const [name, path] of Object.entries(pages)) {
    report.pages[name] = await run(browser, name, path);
  }
}
finally {
  await browser.close();
}

const output = JSON.stringify(report, null, 2) + '\n';
if (process.env.RECORD_OUTPUT) {
  writeFileSync(process.env.RECORD_OUTPUT, output);
}
process.stdout.write(output);
