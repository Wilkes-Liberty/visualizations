# Visualizations

I use Visualizations to give editors a library of approved items, a reusable
Media source and a report of blocks placed in individual page layouts.
Providers supply the viewer. No external SDK loads on the report or library.

## Site builder walkthrough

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
   ArcGIS also runs independently.
3. Give trusted reviewers **View the visualization library and placements**.
   Open **Content → Visualizations → Library** to confirm available choices.
   Provider settings require their own administrative permission.

## Publish once and reuse

1. Under **Structure → Media types**, add a type named Visualization.
   Select **Visualization** as its source and create the source field.
2. Grant the appropriate create, edit and view permissions for that type.
   Use the site's normal publication, revision and translation workflows.
3. Under **Content → Media**, add an item. Choose an approved visualization,
   describe its key findings and select a loading preference. Provide a
   nearby data table or accessible download for detailed results.
4. Reference that media from content and render it as a rendered entity.
   Enable Media Library to use its picker. For a single use, add a
   Visualization field directly to the content type or place the provider
   block in Layout Builder.

The field stores a provider/item reference, a plain text alternative and a
loading preference. An unavailable item displays its text alternative.
The viewer checks block access on every cache variation. A provider's
interactive settings and external service terms still apply.

## Find placements

**Content → Visualizations** searches current node layout overrides by
default-language page title and block type. Results respect node access
and each operation checks its own route. This report excludes shared
layout defaults, historical revisions and indirect Media references.

## Extend

Register a block with hook_visualizations_info(). See visualizations.api.php
for the item format and override example. Only register public catalog labels.
Keep provider keys stable, supply cache tags for approvals, and honor the
alternative, inherit, request and immediate settings. Return render arrays
with cache metadata and attach viewer libraries only when needed.

## Maintainers

- [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda)
- [Wilkes & Liberty, LLC](https://wilkesliberty.com)

GPL-2.0-or-later. Report issues in the
[project queue](https://git.drupalcode.org/project/visualizations/-/work_items).
