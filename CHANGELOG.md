# Visualizations changes

## 1.0.0-rc1 (candidate)

Qualify Drupal 10.3 and 11 labs with reusable harness scripts. Rehearse
populated upgrades from alpha1, alpha2 and alpha3, including a second
configuration import and rollback to alpha3. Headless Chromium checks
cover a 320px layout, keyboard use, reduced motion, scriptless pages,
failed map assets, French UI labels and MapLibre WebGL cleanup. Optional
Charts, Entity Usage, Tool API, MCP Sentinel and Audit Chain are installed
in the lab when Composer can resolve them so those tests run instead of
skipping. The package requirements hook uses the Drupal 11
LegacyRequirementsHook attribute. Native chart markup stays in place when
Charts is enabled on Drupal 10.3.

Rebuild Drupal caches after updating. The update requires no new
permissions or configuration. Public work items 1–11 remain open for
external-only checks that this environment cannot perform.

## 1.0.0-beta1 (candidate)

Document the 1.x provider compatibility policy and pin a third-party
contract for maps and 3D items. Reuse one Media item on a second host
through the field widget and formatter without leaking pending
translations. Filter the layout inventory by language. Release MapLibre
WebGL contexts when a placement closes. Help remains usable without Tour.

Rebuild Drupal caches after updating. The update requires no new
permissions or configuration. See issues
[#1](https://git.drupalcode.org/project/visualizations/-/work_items/1)
through
[#11](https://git.drupalcode.org/project/visualizations/-/work_items/11)
for remaining qualification work. This candidate does not close those
issues.

## 1.0.0-alpha3

Immediate and queued ZIP previews now show the deadline and time zone for saving a draft. An expired preview still requires a fresh upload.

Rebuild Drupal caches after updating. The update requires no new permissions or configuration. See [issue #11](https://git.drupalcode.org/project/visualizations/-/work_items/11) for the remaining work.

## 1.0.0-alpha2

Review placements of shared Media with optional [Entity Usage](https://www.drupal.org/project/entity_usage). Recheck access, translations and actual references before listing a host. Use the optional providers for on-demand maps, charts and approved embeds. A separate private ZIP workflow can prepare moderated drafts after validation.

On compatible Drupal 11.4 sites, you can offer a read-only tool through the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector) with [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) governance. You can also enable [Audit Chain](https://www.drupal.org/project/audit_chain) independently. Both options are disabled by default. See the [setup instructions](README.md).

### Upgrading from alpha1

Back up the site and test the upgrade on a copy. Run the normal Drupal
database updates and rebuild caches. Review any new permissions before
assigning them. No additional feature needs to be enabled on upgrade.

Keep package import disabled until private storage, moderation and scanning are verified. Use compatible [Upload Guard](https://www.drupal.org/project/upload_guard), [ArcGIS](https://www.drupal.org/project/arcgis) and [3D Models](https://www.drupal.org/project/models_3d) releases for package workflows.

This is a prerelease for testing. Keep a matching database and code
snapshot for rollback. Remove new feature configuration and references
before removing supporting code.
