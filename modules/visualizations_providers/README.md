# Visualizations Providers

This optional module adds one **Approved chart, map or report** block and a
shared set of choices for Visualizations fields and Media. It ships with an
empty catalog. Install only the libraries needed for the maps you publish.

## Add a public item

1. Enable **Visualizations Providers**. Give trusted reviewers **Approve
   public charts, maps and reports**. Viewing placement reports alone does
   not grant this permission.
2. Open **Configuration → Media → Public charts, maps and reports**. Choose
   a stable machine name, a provider, a descriptive title and a plain text
   source credit. Record the data owner, collection date and reuse terms.
   For maps, use **Map source link** to link the credit to a public HTTPS
   page about the layer or its license. The link remains available if the
   map cannot load. Leave it blank to show a plain text credit.
3. Enter the provider details below. Verify publication rights, privacy,
   accessibility and licensing before selecting the approval checkbox.
   Save and check **Content → Visualizations → Library**.
4. Choose the item in a Visualization field, Media item or Layout Builder
   block. Describe the findings in the text alternative. Supply an accessible
   table or download near a complex report or map.
5. To withdraw an item, open its **Review** link and save without checking
   approval. Every placement falls back to its text alternative. Each save
   requires fresh confirmation. Keep the same identifier when revising an
   item to preserve existing references.

All entries, including withdrawn ones, are exportable site configuration.
Never enter personal or restricted information, private URLs or credentials.
Only approve public data you can redistribute. An alternative must also be
safe to display. Withdrawing an item does not delete configuration history
or unpublish a report at its source.

## Local bar chart

Enter a unit such as km and up to 50 distinct categories. For example, enter one category and value per line.

    North|2.45
    South|0

Use nonnegative decimal values without thousands separators. The same
observations produce the bars and table, with the largest value setting
the scale. Empty series and negative or exponential values are rejected.
Text values and source credits work without JavaScript. This provider
needs no charting library or data service and does not enable
[Charts](https://www.drupal.org/project/charts). Evaluate that module
separately if a site needs a different engine. Withdrawn or invalid items
remain in configuration but never render their values.

## Maps

Keep the selected SDK under the Drupal web root. Use a reviewed, pinned
distribution, retain license notices and manage upgrades with the site.
Rebuild Drupal caches after installing or removing assets.

- **Leaflet** uses the Leaflet 1.x browser build. Install
  [Leaflet](https://leafletjs.com/download.html) with its distribution
  assets in /libraries/leaflet/dist/ including leaflet.js and leaflet.css.
  This is a raster map suitable for devices without WebGL.
- **MapLibre GL JS** uses the browser build exported as maplibregl.
  Install [MapLibre GL JS](https://maplibre.org/maplibre-gl-js/docs/) in
  /libraries/maplibre-gl/dist/ including maplibre-gl.js and maplibre-gl.css.
  Check WebGL support and the worker policy of the selected build
  under the site's Content Security Policy.

Supply same-site public XYZ PNG tiles, 256 pixels square, for zoom levels
0 through 18. A directory of /tiles/streets resolves to
/tiles/streets/{z}/{x}/{y}.png below the Drupal base path. Serve these
files directly without redirects, authentication or third-party proxies.
Tile requests can reveal the viewed area in server logs. Provide only
tiles licensed for self-hosting and compatible with visible plain text
attribution. The module does not download tiles or accept remote styles.

Specify the initial latitude, longitude and zoom. Map loading starts only
when the visitor opens the view. Missing SDK files leave the summary and
credits visible with an availability message. Closing a map calls the SDK
remove method, stops animation and loses the WebGL context when the engine
exposes one. Test touch, keyboard zoom, panning and a 320px layout on
supported devices. Check that the map does not capture page scrolling
before activation. Offline or blocked tiles leave the text alternative.

## External reports

Use exactly one of these URL formats.

- **Tableau Public** accepts https://public.tableau.com/views/Workbook/View
  with simple workbook and view names. Remove share parameters and check
  that the author permits public embedding.
- **Microsoft Power BI** accepts https://app.powerbi.com/view?r=PUBLIC_CODE
  from [Publish to web](https://learn.microsoft.com/en-us/power-bi/collaborate-share/service-publish-to-web).
  Confirm tenant approval and public release of the underlying data. Never
  use this for restricted reports or reports that require sign-in.

Review each provider's terms and privacy policy separately. The module
does not verify a report's actual permissions or supply a license. Allow
the chosen provider origin in the site's frame policy only when approved.
Each placement discloses the external contact and waits for a visitor
action even when a field requests immediate rendering. Opening a report loads it in a
sandboxed frame without a referrer. Closing the report removes the frame
but leaves third-party cookies in place. Sites that require a separate consent
manager must satisfy that requirement before enabling external reports.

An invalid URL yields only the text alternative. Browsers cannot reliably
report denied access or loading failures inside cross-origin frames.
Check published reports as an anonymous visitor and keep the text
alternative useful when frames, scripts or cookies are blocked.

## Attach and detach

Provider JavaScript must use `Drupal.behaviors` with `once()` so two
copies of the same map, or a map beside a different visualization, share
one library download and one handler per placement. On `detach` with
trigger `unload` (Layout Builder AJAX replace or remove), call
`once.remove()`, drop listeners and observers, cancel animation frames
and lose any WebGL context. A later attach of the same provider must
respond once per action. Visitors who never open the view download the
behavior script only, not the map engine. Pages with no placements request
neither.

The test module `visualizations_lifecycle_test` ships two small local
providers (Alpha and Beta) so this can be reproduced without Leaflet,
MapLibre or an external report. Enable it on a development site and open:

- a page with no visualization blocks
- a single Alpha placement
- two Alpha placements, including one with immediate loading
- Alpha beside Beta
- `/visualizations-lifecycle-test/ajax` to replace Alpha, remove Beta
  and reattach Beta

`tests/src/Functional/LifecyclePlacementTest.php` checks the four page
shapes and that each library appears once. FunctionalJavascript coverage
in `tests/src/FunctionalJavascript/ProviderLifecycleTest.php` clicks
consent, asserts one engine request, verifies observer and animation
cleanup after AJAX, and retries a missing engine from the keyboard
without moving focus off the control. From this module’s directory,
`node --test tests/js/viewer.test.mjs` and
`node --test ../../tests/modules/visualizations_lifecycle_test/tests/js/lifecycle.test.mjs`
run the same checks against local doubles.

## Verification

Run the Drupal PHPUnit tests in `tests/src/Kernel` and
`tests/src/FunctionalJavascript`. From this module’s
directory, run `node --test tests/js/viewer.test.mjs`.
The JavaScript tests use local doubles for the browser and SDKs.
They make no provider calls. `tests/harness/run-playwright.sh` runs the
same placements in headless Chromium at 320px, with keyboard only, reduced
motion, JavaScript disabled, a failed SDK, a second language and MapLibre
WebGL cleanup. `tests/harness/record-lifecycle.sh` records cold and warm
requests, transferred bytes, long tasks, layout shifts and retained heap
for those pages after repeated open and close. For each enabled provider,
also verify an authorized real item in a test site, inspect network
requests before and after activation and confirm both opening and closing
with the keyboard. Withdraw the item and verify existing placements again
after caching.

### Reproduce the browser measurements

From the project root on a disposable checkout, run
`tests/harness/prepare-lab.sh d11 --install-site`, then
`tests/harness/serve.sh d11`. In a second terminal, run
`tests/harness/record-lifecycle.sh d11` from the same directory.
Set `RECORD_OUTPUT` to choose where to save the JSON file. Set
`PLAYWRIGHT_EXECUTABLE_PATH` to use a local Chromium executable.
Use the same browser, local map libraries and server settings for comparisons.

The fixture uses one local district layer for both map engines, with the same
description and source link. The recorder visits an empty page, one map, a
repeated map, mixed maps and an AJAX form. Each page starts in
a new browser context and loads twice to compare cold and warm requests.
It opens and closes the maps five times. On the form it replaces one
placement, removes another and reattaches it five times. The test fails
if resources remain active or the empty page requests a viewer.

Compare the resource counts, transferred bytes including the document,
long task durations and layout shifts before and after the cycles. A
missing observation API produces a null value. The heap difference compares
two forced garbage collections within one document. It includes loaded
libraries and other page state, so a positive difference alone does not
establish a leak. Recheck unusual changes under the same conditions.

## Approved metadata and individual review

The optional **Read approved visualization data** permission controls
`GET /visualizations/public/{id}`. The response contains kind, title and
attribution. A chart includes unit and rows, a map includes the local tile
directory, initial coordinates, zoom and optional source link. A hosted report includes
only its approved source URL. Render labels as text. Supply the surrounding
placement's text alternative and require visitor activation for maps and
reports. Never treat an API read as consent. Withdrawal invalidates the
catalog cache tag and returns an unavailable response.

If your version of [Content Doctor](https://www.drupal.org/project/content_doctor) supports exact report matching,
you can opt in on the approval form. A single approved URL can be proposed for an individual
draft. Duplicate matches, unsupported embeds and extra parameters are not
eligible. Check the proposal and equivalent data before saving. Approval
alone never rewrites a page.
