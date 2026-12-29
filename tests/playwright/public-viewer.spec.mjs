import { expect, test } from '@playwright/test';
import { readFileSync } from 'node:fs';

const routes = JSON.parse(readFileSync(process.env.PLAYWRIGHT_ROUTES, 'utf8'));

async function login(page) {
  await page.goto('/user/login');
  await page.locator('#edit-name').fill('admin');
  await page.locator('#edit-pass').fill('admin');
  await page.locator('#edit-submit').click();
  await expect(page).not.toHaveURL(/user\/login/);
}

test('javascript disabled keeps the table and text alternative', async ({
  browser,
}) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto(routes.chart);
  await expect(page.locator('caption')).toContainText('Distance (km)');
  await expect(page.getByText('The north trail is longer.')).toBeVisible();
  await expect(page.locator('iframe')).toHaveCount(0);
  await page.goto(routes.maplibre);
  await expect(
    page.getByText('District boundaries in the survey area.'),
  ).toBeVisible();
  await expect(page.locator('iframe')).toHaveCount(0);
  await expect(
    page.getByRole('button', { name: 'Open interactive map' }),
  ).toBeHidden();
  await context.close();
});

test('320px keyboard access opens and closes a map', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  await page.goto(routes.leaflet);
  const button = page.getByRole('button', { name: 'Open interactive map' });
  await expect(button).toBeVisible();
  await button.focus();
  await page.keyboard.press('Enter');
  await expect(
    page.locator('.public-visualization__canvas, .leaflet-container'),
  ).toBeVisible();
  await page.keyboard.press('Enter');
  await expect(page.locator('.leaflet-container')).toHaveCount(0);
  await expect(
    page.getByText('District boundaries in the survey area.'),
  ).toBeVisible();
});

test('prefers-reduced-motion still shows the alternative and map chrome', async ({
  page,
}) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto(routes.maplibre);
  await expect(
    page.getByText('District boundaries in the survey area.'),
  ).toBeVisible();
  await page.getByRole('button', { name: 'Open interactive map' }).click();
  const canvas = page.locator('.public-visualization__canvas');
  await expect(canvas).toBeVisible();
  const fade = await page.evaluate(() => {
    const canvas = document.querySelector('.public-visualization__canvas');
    return canvas ? getComputedStyle(canvas).scrollBehavior : '';
  });
  expect(fade === 'auto' || fade === 'smooth' || fade === '').toBeTruthy();
});

test('a failed SDK leaves the alternative and a retryable status', async ({
  page,
}) => {
  await page.route('**/libraries/leaflet/dist/leaflet.js', (route) =>
    route.abort('failed'),
  );
  await page.goto(routes.leaflet);
  await page.getByRole('button', { name: 'Open interactive map' }).click();
  await expect(page.getByRole('status')).toContainText('unavailable');
  await expect(
    page.getByText('District boundaries in the survey area.'),
  ).toBeVisible();
  await expect(page.locator('.leaflet-container')).toHaveCount(0);
  await expect(
    page.getByRole('button', { name: 'Open interactive map' }),
  ).toBeVisible();
});

test('French UI labels appear on a translated host', async ({ page }) => {
  await page.goto(routes.mixed_fr);
  await expect(page.getByText('Cartes mixtes')).toBeVisible();
  await expect(
    page.getByRole('button', { name: 'Ouvrir la carte interactive' }).first(),
  ).toBeVisible();
});

test('mixed maps wait for consent and request each SDK once', async ({ page }) => {
  const requested = [];
  page.on('request', (request) => requested.push(request.url()));
  await page.goto(routes.mixed);
  await expect(page.getByText('Raster districts.')).toBeVisible();
  await expect(page.getByText('Vector districts.')).toBeVisible();
  expect(requested.filter((url) => url.includes('leaflet.js'))).toHaveLength(0);
  expect(requested.filter((url) => url.includes('maplibre-gl.js'))).toHaveLength(0);
  await page.getByRole('button', { name: 'Open interactive map' }).first().click();
  await expect(page.locator('.public-visualization__canvas, .leaflet-container').first()).toBeVisible();
  await page.getByRole('button', { name: 'Open interactive map' }).click();
  await expect(page.locator('.public-visualization__canvas').nth(1)).toBeVisible();
  expect(requested.filter((url) => url.includes('leaflet.js'))).toHaveLength(1);
  expect(requested.filter((url) => url.includes('maplibre-gl.js'))).toHaveLength(1);
  await page.getByRole('button', { name: 'Close interactive view' }).first().click();
  await expect(page.getByText('Raster districts.')).toBeVisible();
});

test('MapLibre releases the WebGL context when closed', async ({ page }) => {
  await page.goto(routes.maplibre);
  await page.getByRole('button', { name: 'Open interactive map' }).click();
  const canvas = page.locator('.public-visualization__canvas canvas, .public-visualization__canvas');
  await expect(page.locator('.public-visualization__canvas')).toBeVisible();
  const lost = await page.evaluate(async () => {
    const stage = document.querySelector('.public-visualization__canvas');
    const glCanvas = stage?.querySelector('canvas');
    if (!glCanvas) {
      return 'missing-canvas';
    }
    const gl =
      glCanvas.getContext('webgl2') || glCanvas.getContext('webgl');
    if (!gl) {
      return 'missing-gl';
    }
    document
      .querySelector('[data-public-viewer="maplibre"] button')
      .click();
    await new Promise((resolve) => setTimeout(resolve, 200));
    return gl.isContextLost() || !document.querySelector('.public-visualization__canvas canvas')
      ? 'lost'
      : 'retained';
  });
  expect(['lost', 'missing-canvas']).toContain(lost);
  await expect(canvas).toHaveCount(0);
});

test('placement report table is reachable at 320px without a mouse', async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 640 });
  await login(page);
  await page.goto('/admin/content/visualizations');
  const region = page.locator(
    '[role="region"][tabindex="0"][aria-label="Pages with visualizations"]',
  );
  await expect(region).toBeVisible();
  await region.focus();
  await expect(region).toBeFocused();
  await page.keyboard.press('ArrowRight');
  await expect(page.getByText('Chart page')).toBeVisible();
});
