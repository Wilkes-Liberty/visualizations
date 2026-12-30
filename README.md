# Visualizations

Editors can choose a chart, map or report from an approved library and
reuse it across pages. Use the placement report to find pages that need
review before changing or withdrawing an item. The library and report
work without loading a viewer or contacting an external provider.

For more options, see the guides to [charts, maps and external reports](modules/visualizations_providers/README.md)
and [reviewing private ZIP uploads](modules/visualizations_package/README.md).

## Core compatibility and upgrades

Use a supported Drupal 11 release for new sites. The base module still
declares compatibility with Drupal 10.3 and later 10.x releases for sites
in transition. [Drupal 10 has reached end of life](https://www.drupal.org/project/drupal/releases/10.6.24).
A fresh install on that branch can fail dependency resolution.

Back up the database and files, run database updates and rebuild caches.
Check the placement report and an existing page as a signed-out visitor.
The optional application host requires separate setup. Leave launches
disabled until a reviewer has checked the host and the package. See the [change history](CHANGELOG.md).

## Can I reuse an application with its own navigation?

For a self-contained tour or simulation, the optional
[Interactive applications module](modules/visualizations_app/README.md)
lets a trusted publisher review a ZIP and place it as reusable Media.
It requires a separate application host, private storage and
[Upload Guard](https://www.drupal.org/project/upload_guard).
Visitor launches start disabled. [Compare the access options](modules/visualizations_app/README.md#choose-the-access-policy)
for public packages, protected file requests and optional
[File Gate](https://www.drupal.org/project/file_gate) role checks.

| Task | Install or enable | Additional requirements |
| --- | --- | --- |
| Reuse a single model | [3D Models](https://www.drupal.org/project/models_3d) and its optional Media library module | Core Media Library and the viewer libraries for your format |
| Assemble a scene from parts | [3D Models](https://www.drupal.org/project/models_3d) and its scene module | Core Media Library, private storage and [Upload Guard](https://www.drupal.org/project/upload_guard) with a scanner |
| Show a chart, map or report | [Visualizations Providers](modules/visualizations_providers/README.md) | Approved catalog entries. Maps use [ArcGIS](https://www.drupal.org/project/arcgis). External reports need the provider's publication settings. |
| Inspect data in a ZIP | [Visualization package import](modules/visualizations_package/README.md) | Core Content Moderation, private storage and the storage and download modules from [Upload Guard](https://www.drupal.org/project/upload_guard) |
| Preserve an application's navigation | [Interactive applications](modules/visualizations_app/README.md) | Isolated host, private storage, PHP ZIP and [Upload Guard](https://www.drupal.org/project/upload_guard) with a scanner |

## Which editor should I use for 3D models?

[3D Models](https://www.drupal.org/project/models_3d) can run independently.
If your installation includes its optional Media editors, use **Content →
Media → Add media**. Choose **3D model** to reuse a single public file.
Choose **3D scene** to combine OBJ or STL parts from a ZIP or published
Media. A scene requires private storage and a working
[Upload Guard](https://www.drupal.org/project/upload_guard) scanner.

The library and package import page link to each editor you can use. If an
editor is missing, check that the corresponding module and Media type are
enabled and that you can create that type. You also need **Import and assemble 3D
scenes** for the scene editor.

## Setup guide

With core Help enabled, open **Help → Setting up a visualization library**
(`/admin/help/topic/visualizations.setup`). The walkthrough explains setup,
access and verification. The instructions below also work without Help.

## Browsing placements

Open Content → Visualizations. Enter part of a page title or choose a type
and select Filter. Reset clears both filters. On a narrow screen, tab to
the pages table and use the left and right arrow keys to reach additional
columns. Tab again to follow links or open the operations menu.

## Set up a provider

1. Enable Visualizations. Drupal enables Media, Node and Layout Builder.
2. For maps and scenes, install and enable
   [ArcGIS](https://www.drupal.org/project/arcgis). Under **Configuration →
   Media → ArcGIS**, approve a public item and review the loading settings.
   [ArcGIS](https://www.drupal.org/project/arcgis) also runs independently.
3. Give trusted reviewers **View the visualization library and placements**.
   Open **Content → Visualizations → Library** to confirm available choices.
   Provider settings require their own administrative permission.
   After a shapefile package is scanned, authors with **Draft accessible
   tables from shapefile attributes** can choose DBF fields and save an
   unpublished data table. Reviewers with **Review visualization attribute
   tables** check it under **Content → Visualizations → Attribute tables**.
   Saving a table never publishes it.

## Set limits for attribute table drafts

Grant **Administer visualization attribute table limits** to the people who
manage import limits. Open **Configuration → Media → Visualization attribute
table limits** or select **Configure** for Visualizations on the Extend page.
The form works without a provider. Managing a provider, drafting a table,
reviewing a table and changing these limits each require separate permissions.

| Setting | Default | Range on this form |
| --- | ---: | ---: |
| Rows | 500 | 1–2,000 |
| Columns | 32 | 1–64 |
| Width of each field in bytes | 254 | 1–254 |
| Uncompressed DBF size in bytes | 1,048,576 | 65–4,194,304 |

The size limit includes the header. A header with one field needs at least
65 bytes. Each column counts even when the author excludes it from the draft.
Authors can inspect field names before the row check. Drafting counts every
record, including records marked as deleted. Deleted records stay out of the
saved table. A file that exceeds a limit is rejected in full. These settings
leave existing tables, scanner policy and package upload limits unchanged.

The form uses the existing `visualizations.attribute_table.settings`
configuration. A site override makes that setting read-only. If an existing
stored value is outside the form's range, leave its input blank to keep it or
enter a new value within the range. The reader continues to enforce the
dBASE field width limit of 254 bytes even if an override specifies more.

## Publish once and reuse

1. Under **Structure → Media types**, add a type named Visualization.
   Select **Visualization** as its source and create the source field.
2. Grant the appropriate create, edit and view permissions for that type.
   Use the site's normal publication, revision and translation workflows.
3. Under **Content → Media**, add an item. Choose an approved visualization,
   describe its key findings and select a loading preference. Provide a
   nearby data table or accessible download for detailed results.
4. Add a Media reference field to your content type. Under **Manage display**,
   choose **Rendered entity** for the field.
   Enable Media Library to use its picker. For a single use, add a
   Visualization field directly to the content type or place the provider
   block in Layout Builder.

The field stores the provider and item IDs, a text alternative and a
loading preference. An item always needs its text alternative, even when the
field is optional. An unavailable item displays its text alternative.
The viewer checks block access on every cache variation. A provider's
interactive settings and external service terms still apply.

## Place the same Media on several pages

1. Publish a Media item with the Visualization source. For translated
   alternatives, make the source field translatable and publish each language.
2. In Layout Builder, choose **Media → Visualization from Media** and
   select the published item by name. The layout preview shows the
   alternative without opening the viewer.
3. Leave **Use the Media setting** selected, or choose a loading preference
   for this placement. Other pages retain their own settings. Review the
   provider's privacy policy before choosing automatic loading.
4. Save the layout. Check both pages as a visitor in each language. Save
   a draft and confirm both pages still use the published revision.
   Publishing a revision updates existing placements.

The block stores the Media UUID and loading choice. It uses Drupal's
content language fallback and checks Media and field access. Removing
provider approval leaves the published alternative. Unpublishing or
deleting the Media hides the placement. Review its uses before deleting
it. These checks do not grant access to the underlying data.

## Find placements

**Content → Visualizations** searches current node layout overrides by
default-language page title and block type. Results respect node access
and each operation checks its own route. Check **Withdrawn** to list
pages that still use an item after its approval was withdrawn, including
ArcGIS catalog items when that module is enabled. Approved items are
omitted. Each row links to its host page. The report does not change any
content.

Open **Media placements** and choose one Visualization Media item to see
current node reference fields and reusable Media blocks in individual page
layouts. Check **Withdrawn** without choosing an item to list every visible
page that still references withdrawn Media, or choose one withdrawn item
to narrow the list. The report checks access to each host translation, visible
reference fields and the resolved translation of the Media item. It groups references by
page translation in each table.

### Optional [Entity Usage](https://www.drupal.org/project/entity_usage) integration

To include indexed placements, enable [Entity Usage](https://www.drupal.org/project/entity_usage)
and configure it to track Media targets, node sources and Media embeds.
For sites with [Paragraphs](https://www.drupal.org/project/paragraphs), include entity references and Paragraph sources
where available. [Entity Usage](https://www.drupal.org/project/entity_usage) 5 records these under the parent page field.
Use the site's [Entity Usage](https://www.drupal.org/project/entity_usage) rebuild procedure for existing content. We tested
version 8.x-2.3 on Drupal 10 and 5.0.1 on Drupal 11.4.

Report readers need both `access visualization reports` and
`access entity usage statistics` for the indexed table. Review the broader
access to usage statistics before granting it. Removing that permission
or uninstalling [Entity Usage](https://www.drupal.org/project/entity_usage) leaves the direct and layout tables available.
Older services without bounded lookups are skipped. Visualizations grants
no permissions and starts no tracking or rebuild jobs.

The report reads up to 250 indexed relationships per selected Media item.
It verifies native Media tags in active Media-embed formats without running
filters, skipping individual values or summaries over 128 KiB. It also
checks up to 250 Paragraph items directly attached to pages for visible
Media references and embeds. Each match requires the current host revision,
the referenced Paragraph revision, matching translations and readable
fields. Results show the host field and omit raw index entries.

Shared layout defaults, deeper nesting, unsupported text and non-default
page revisions are outside this report. Historical Layout Builder revisions,
including drafts that were later discarded, cannot be counted. A missing
row can also reflect access restrictions, stale or incomplete indexing, or
the limits above. Review other possible uses before deleting Media. These
checks run only in the report and add no work to ordinary page views.

When more than one language is installed, the layout inventory can filter
by language. The default search uses each page's default language. Media
placement tables still group current translations of each host. The
Withdrawn filter uses the same access, translation and revision checks
and runs only when the report is viewed. Direct Visualization fields on
content types, shared layout defaults and historical revisions stay
outside both reports.

## Build a provider

Register a block with `hook_visualizations_info()`. See [the API examples](visualizations.api.php)
for the item format, override example and 1.x compatibility policy. Only
register public catalog labels. Keep provider keys stable, supply cache tags
for approvals, and honor the alternative, inherit, request and immediate
settings. Return render arrays with cache metadata and attach viewer
libraries only when needed. Optional `publicData()` implementations must
return the documented fields for maps and models without scripts or HTML.
The contract test module under `tests/modules/visualizations_contract_test`
pins one licensed map fixture and one glTF fixture.

Help under **Help → Setting up a visualization library** works with or
without the optional Tour module. The base module does not require
[Charts](https://www.drupal.org/project/charts); the shipped chart provider
renders an accessible table. Evaluate that project independently if you
need a different engine.

## Maintainers

- [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda)
- [Wilkes & Liberty, LLC](https://wilkesliberty.com)

GPL-2.0-or-later. Report issues in the
[project queue](https://git.drupalcode.org/project/visualizations/-/work_items).

## Optional audit logging and governed reads

The base module works without the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector), [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) or [Audit Chain](https://www.drupal.org/project/audit_chain).
Both features below are off by default. Leave them disabled on sites that
have no approval for the corresponding integration.

- Use [Audit Chain](modules/visualizations_audit_chain/README.md) to record changes to Visualization Media.
  These records stay in Drupal. The integration needs Drupal 11.4 or later on the 11.x line and [Audit Chain](https://www.drupal.org/project/audit_chain) 1.14.2 or later.
- Use the [read-only tool](modules/visualizations_mcp/README.md) to list installed providers and item counts within the configured limit.
  Enable this only on approved sites with [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) governance, a
  verified identity, explicit read permissions and a site-specific tool mapping.

The tool requires Drupal 11.4 or later on the 11.x line,
[MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) 3.10.3 or later
and [Tool API](https://www.drupal.org/project/tool) 1.0.0-beta11 or later.
The [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector)
runs separately. Neither feature grants roles automatically. Review the requirements and
privacy settings for each feature separately before enabling it.
