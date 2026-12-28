# Visualizations changes

## 1.0.0-alpha3

Immediate and queued ZIP previews now show the deadline and time zone for saving a draft. An expired preview still requires a fresh upload.

Rebuild Drupal caches after updating. The update requires no new permissions or configuration. See [issue #11](https://git.drupalcode.org/project/visualizations/-/work_items/11) for the remaining work.

## 1.0.0-alpha2

Review placements of shared Media with optional Entity Usage. Recheck access, translations and actual references before listing a host. Use the optional providers for on-demand maps, charts and approved embeds. A separate private ZIP workflow can prepare moderated drafts after validation.

The base module works without MCP, Sentinel or Audit Chain. On compatible
Drupal 11.4 sites, the optional read-only MCP tool requires MCP Sentinel.
The separate Audit Chain observer works without a connector. Both features
are disabled by default. See the [setup instructions](README.md).

### Upgrading from alpha1

Back up the site and test the upgrade on a copy. Run the normal Drupal
database updates and rebuild caches. Review any new permissions before
assigning them. No additional feature needs to be enabled on upgrade.

Keep package import disabled until private storage, moderation and scanning are verified. Use compatible Upload Guard, ArcGIS and 3D Models releases for package workflows.

This is a prerelease for testing. Keep a matching database and code
snapshot for rollback. Remove new feature configuration and references
before removing supporting code.
