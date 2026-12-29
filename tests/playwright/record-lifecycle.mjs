/**
 * @file
 * Records cold and warm loading cost for visualization placement pages.
 */

import { chromium } from '@playwright/test';
import { readFileSync, writeFileSync } from 'node:fs';

const routesFile = process.env.PLAYWRIGHT_ROUTES;
const baseURL = process.env.PLAYWRIGHT_BASE_URL || 'http://127.0.0.1:8888';

if (!routesFile) {
  console.error('Set PLAYWRIGHT_ROUTES to the lab playwright-routes.json file.');
  process.exit(2);
}

const routes = JSON.parse(readFileSync(routesFile, 'utf8'));
const pages = {
  zero: routes.trail,
  single: routes.leaflet,
  mixed: routes.mixed,
};

function summarize(entries) {
  const scripts = entries.filter((entry) =>
    /\.(js|css)(\?|$)/.test(entry.name),
  );
  const viewers = scripts.filter((entry) =>
    /leaflet|maplibre|visualizations_providers\/js\/viewer/.test(entry.name),
  );
  const bytes = entries.reduce(
    (sum, entry) => sum + (entry.encodedBodySize || 0) + (entry.transferSize || 0),
    0,
  );
  return {
    resources: entries.length,
    scripts: scripts.length,
    viewerAssets: viewers.map((entry) => entry.name),
    transferredBytes: bytes,
  };
}

async function metrics(page, url, warm) {
  const client = await page.context().newCDPSession(page);
  await client.send('Performance.enable');
  if (!warm) {
    await page.goto(url, { waitUntil: 'networkidle' });
  }
  else {
    await page.reload({ waitUntil: 'networkidle' });
  }
  const resources = await page.evaluate(() =>
    performance.getEntriesByType('resource').map((entry) => ({
      name: entry.name,
      encodedBodySize: entry.encodedBodySize,
      transferSize: entry.transferSize,
      duration: entry.duration,
    })),
  );
  const shift = await page.evaluate(() => {
    const shifts = performance.getEntriesByType('layout-shift');
    return shifts.reduce((sum, entry) => sum + (entry.value || 0), 0);
  });
  const longTasks = await page.evaluate(() =>
    performance.getEntriesByType('longtask').map((entry) => entry.duration),
  );
  const heap = await page.evaluate(() => performance.memory?.usedJSHeapSize ?? null);
  const perf = await client.send('Performance.getMetrics');
  const jsHeap = perf.metrics.find((metric) => metric.name === 'JSHeapUsedSize');
  return {
    ...summarize(resources),
    layoutShift: shift,
    longTasks,
    heapBytes: jsHeap?.value ?? heap,
  };
}

async function cycleMaps(page) {
  while (await page.getByRole('button', { name: 'Open interactive map' }).count()) {
    await page.getByRole('button', { name: 'Open interactive map' }).first().click();
    await page.locator('.public-visualization__canvas').last().waitFor();
  }
  while (await page.getByRole('button', { name: 'Close interactive view' }).count()) {
    await page.getByRole('button', { name: 'Close interactive view' }).first().click();
  }
}

const browser = await chromium.launch({
  channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome',
  headless: true,
});
const report = { revision: process.env.RECORD_REVISION || '', pages: {} };

for (const [name, path] of Object.entries(pages)) {
  if (!path) {
    continue;
  }
  const page = await browser.newPage({ baseURL });
  const cold = await metrics(page, path, false);
  if (name !== 'zero') {
    await cycleMaps(page);
    await cycleMaps(page);
  }
  const after = await metrics(page, path, true);
  report.pages[name] = { href: path, cold, warmAfterReplacements: after };
  await page.close();
}

await browser.close();
const output = JSON.stringify(report, null, 2) + '\n';
if (process.env.RECORD_OUTPUT) {
  writeFileSync(process.env.RECORD_OUTPUT, output);
}
process.stdout.write(output);
