# Visualizations changes

## 1.0.0

The first stable release of [Visualizations](https://www.drupal.org/project/visualizations)
lets editors reuse approved Media and find its placements. Sites can add
[charts, maps and reports](modules/visualizations_providers/README.md),
[private package review](modules/visualizations_package/README.md) or
[interactive applications](modules/visualizations_app/README.md) independently.
Choose the [access policy](modules/visualizations_app/README.md#choose-the-access-policy)
before enabling visitor launches.

Run Drupal database updates and clear caches. Check an existing placement
in each language and confirm that withdrawing approval leaves the text
alternative available. Keep provider IDs and item keys unchanged so stored
references continue to work. See the [provider compatibility policy](visualizations.api.php)
before updating a custom provider.

## 1.0.0-beta5

Trusted publishers can now preview a complete static application and reuse
it across pages. The optional [Interactive applications module](modules/visualizations_app/README.md)
requires a separate host, local private files and a working
[Upload Guard](https://www.drupal.org/project/upload_guard) scanner.
Sites can require a live session check for each file and optionally use
[File Gate](https://www.drupal.org/project/file_gate) for role checks.
Existing sites keep their current behavior until they opt in.

## 1.0.0-beta4

Administrators can [set limits for attribute table drafts](README.md#set-limits-for-attribute-table-drafts)
under **Configuration → Media → Visualization attribute table limits**.
The limits apply to new table drafts. Existing tables and scanner settings
stay unchanged.

## 1.0.0-beta3

Run database updates after upgrading. Sites that installed an early alpha
could have settings for attribute tables without the storage needed to
save them. The update creates missing storage and preserves existing
settings and drafts.

Editors with permission to create 3D media can follow links from the
visualization library and the package import form when the optional
[3D Models](https://www.drupal.org/project/models_3d) tools are available.
The package form also fits narrow screens.

Map reviewers can link the source credit to a public HTTPS page. Both map
engines keep this link available alongside the text alternative.

## 1.0.0-beta2

Released 2026-12-29.

Repeated and mixed placements share one download of each provider library.
Closing or removing a placement releases its listeners, observers and
animation. A failed library leaves the text alternative, announces the
problem and returns keyboard focus to the same control for retry. Two
local example providers live under tests/modules/visualizations_lifecycle_test
so the attach and detach steps can be reproduced without an external SDK.
Rebuild Drupal caches after updating.

Authors can draft an accessible HTML table from selected dBASE fields of a
scanned shapefile. The table is always saved unpublished for review.

After updating, run database updates, rebuild caches and grant
**Draft accessible tables from shapefile attributes** to authors who should
create these drafts. Grant **Review visualization attribute tables** to
reviewers. Shapefile ZIP scanning remains a separate package-import
workflow; this change reads an already-scanned DBF file.

Visualizations Package can be enabled again: its install check no longer
fails on a missing class. The Help pages for the package and providers
submodules load.

To uninstall the module, first delete the Visualization Media, its Media
types and fields, and the attribute tables. Drupal lists what is still in
use.

Add a Withdrawn filter to the placement and Media reports so reviewers can
list pages that still use an item after its approval was withdrawn,
including ArcGIS catalog items when that module is enabled. The filter
reuses the current access, translation and revision checks, links each
row to its host page and does not change any content. Coverage limits are
stated in the report help and empty states.

## 1.0.0-beta1

Document the 1.x provider compatibility policy and pin a third-party
contract for maps and 3D items. Reuse one Media item on a second host
through the field widget and formatter without leaking pending
translations. Filter the layout inventory by language. The default filter
uses each page’s original language. Closing a placement releases its
MapLibre WebGL context. Help works without the optional
[Tour](https://www.drupal.org/project/tour) module.

Maps respect the visitor’s reduced motion preference. Charts retain their
native markup on Drupal 10.3 when [Charts](https://www.drupal.org/project/charts)
is enabled. The test suite now covers upgrades from all three alphas,
configuration imports, rollback, keyboard navigation and scriptless pages.

Rebuild Drupal caches after updating. The update requires no new
permissions or configuration. See issues
[#1](https://git.drupalcode.org/project/visualizations/-/work_items/1)
through
[#11](https://git.drupalcode.org/project/visualizations/-/work_items/11)
for remaining qualification work. This release leaves those
issues open.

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
