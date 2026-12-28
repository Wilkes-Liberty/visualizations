# Visualizations Audit Chain

Only items using the Visualization Media source qualify. A change to the layout of a host page is outside this observer. One insert, update or delete adds one row with the numeric Media and revision IDs and publication and default-revision flags. A saved draft is not evidence of public availability. No labels, descriptions or file paths are supplied.

Enable `visualizations_audit_chain` only on a compatible Drupal 11.4 site that wants this history. The parent module works independently. This observer needs [Audit Chain](https://www.drupal.org/project/audit_chain) and does not require the [Drupal MCP Connector](https://www.npmjs.com/package/drupal-mcp-connector) or [MCP Sentinel](https://www.drupal.org/project/mcp_sentinel). It creates no permissions and records no views or access checks.

Review retention and privacy first. [Audit Chain](https://www.drupal.org/project/audit_chain) itself records the account ID and request information including the client IP and user agent when available. Confirm the site's signing, encryption and scheduled verification settings separately. Monitor the `visualizations_audit_chain` log channel for append failures. This is an optional activity record. A failed append produces a generic error and cannot certify that every change was captured. It is not a precondition for saving.

Test a change on a disposable site. Confirm exactly one `visualizations` record, then check an unrelated change and a read for zero additional records. Verify the chain. To stop new records uninstall only `visualizations_audit_chain`. Leave the parent and existing [Audit Chain](https://www.drupal.org/project/audit_chain) records intact.
