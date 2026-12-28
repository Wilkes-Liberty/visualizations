# Visualizations Audit Chain

The observer records changes to Media items that use the Visualization source. Each creation, update or deletion adds one record with the Media ID, revision ID, publication status and whether this is the default revision. A saved draft can remain private. The observer omits labels, descriptions and file paths and ignores changes to page layouts.

Enable `visualizations_audit_chain` only on a compatible Drupal 11.4 site that wants this history. The parent module works independently. This observer needs [Audit Chain](https://www.drupal.org/project/audit_chain) and does not require the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector) or [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel). It creates no permissions and records no views or access checks.

Review retention and privacy first. [Audit Chain](https://www.drupal.org/project/audit_chain) itself records the account ID and request information including the client IP and user agent when available. Confirm the site's signing, encryption and scheduled verification settings separately. Monitor the `visualizations_audit_chain` log channel for append failures. This is an optional activity record. If logging fails, Drupal reports a generic error. Editors can still save their changes, so the history may be incomplete.

Test a change on a disposable site. Confirm exactly one `visualizations` record, then check an unrelated change and a read for zero additional records. Verify the chain. To stop recording changes, uninstall only `visualizations_audit_chain`. Leave the parent and existing [Audit Chain](https://www.drupal.org/project/audit_chain) records intact.
